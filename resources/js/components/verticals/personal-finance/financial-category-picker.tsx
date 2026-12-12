import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    Award,
    BriefcaseBusiness,
    Building2,
    CarFront,
    ChartNoAxesCombined,
    Check,
    Gift,
    Gamepad2,
    GraduationCap,
    HeartPulse,
    House,
    Laptop,
    Lightbulb,
    PawPrint,
    Plane,
    Plus,
    Receipt,
    Search,
    Shapes,
    Shirt,
    ShoppingBag,
    Smartphone,
    Sparkles,
    Utensils,
    Wallet,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type FinancialCategoryOption = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    icon?: string | null;
    color?: string | null;
    is_system?: boolean;
};

const icons: Record<string, LucideIcon> = {
    house: House,
    utensils: Utensils,
    'car-front': CarFront,
    'heart-pulse': HeartPulse,
    'graduation-cap': GraduationCap,
    'gamepad-2': Gamepad2,
    lightbulb: Lightbulb,
    shirt: Shirt,
    'paw-print': PawPrint,
    smartphone: Smartphone,
    plane: Plane,
    receipt: Receipt,
    sparkles: Sparkles,
    shapes: Shapes,
    'briefcase-business': BriefcaseBusiness,
    laptop: Laptop,
    'chart-no-axes-combined': ChartNoAxesCombined,
    gift: Gift,
    'building-2': Building2,
    'shopping-bag': ShoppingBag,
    award: Award,
    wallet: Wallet,
};

const iconChoices = [
    ['house', House],
    ['utensils', Utensils],
    ['car-front', CarFront],
    ['heart-pulse', HeartPulse],
    ['graduation-cap', GraduationCap],
    ['gamepad-2', Gamepad2],
    ['lightbulb', Lightbulb],
    ['shirt', Shirt],
    ['smartphone', Smartphone],
    ['plane', Plane],
    ['briefcase-business', BriefcaseBusiness],
    ['gift', Gift],
    ['wallet', Wallet],
    ['shapes', Shapes],
] as const;

const colors = [
    '#0F766E',
    '#D97706',
    '#2563EB',
    '#E11D48',
    '#7C3AED',
    '#0891B2',
    '#059669',
    '#DB2777',
    '#64748B',
];

export function FinancialCategoryPicker({
    categories,
    type,
    value,
    onChange,
    disabled = false,
    canCreate = true,
    createUrl = '/personal-finance/categories',
}: {
    categories: FinancialCategoryOption[];
    type: 'income' | 'expense';
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    canCreate?: boolean;
    createUrl?: string;
}) {
    const [search, setSearch] = useState('');
    const [adding, setAdding] = useState(false);
    const form = useForm({ type, name: '', icon: 'shapes', color: colors[0] });
    const filtered = useMemo(
        () =>
            categories.filter(
                (item) =>
                    item.type === type &&
                    item.name
                        .toLocaleLowerCase('fa')
                        .includes(search.trim().toLocaleLowerCase('fa')),
            ),
        [categories, type, search],
    );
    const selected = categories.find((item) => String(item.id) === value);
    const SelectedIcon = selected
        ? icons[selected.icon || 'shapes'] || Shapes
        : Shapes;

    const create = (event: React.FormEvent) => {
        event.preventDefault();
        const name = form.data.name.trim();
        if (!name) return;

        form.transform((data) => ({ ...data, type, name }));
        form.post(createUrl, {
            preserveScroll: true,
            onSuccess: () => {
                router.reload({
                    only: ['categories'],
                    preserveScroll: true,
                    onSuccess: (page) => {
                        const refreshed =
                            (
                                page.props as unknown as {
                                    categories?: FinancialCategoryOption[];
                                }
                            ).categories ?? [];
                        const created = refreshed.find(
                            (item) => item.type === type && item.name === name,
                        );

                        if (created) {
                            onChange(String(created.id));
                            toast.success(
                                'دسته‌بندی «' + name + '» با موفقیت ساخته شد.',
                                {
                                    description:
                                        'از وقتی که برای نظم مالی‌تان می‌گذارید، سپاسگزاریم.',
                                },
                            );
                            form.reset('name');
                            setAdding(false);
                            setSearch('');
                        } else {
                            toast.error(
                                'فهرست دسته‌بندی‌ها به‌روزرسانی نشد. دوباره تلاش کنید.',
                            );
                        }
                    },
                });
            },
            onError: (errors) => {
                toast.error(
                    String(
                        Object.values(errors)[0] ?? 'ساخت دسته‌بندی انجام نشد.',
                    ),
                );
            },
        });
    };

    return (
        <div className="space-y-2">
            <div className="flex items-center justify-between gap-2">
                <span className="text-sm font-medium">
                    {type === 'expense' ? 'دسته هزینه' : 'دسته درآمد'}
                </span>
                <button
                    type="button"
                    disabled={!canCreate || disabled}
                    onClick={() => setAdding((current) => !current)}
                    className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    {adding ? (
                        <X className="size-3.5" />
                    ) : (
                        <Plus className="size-3.5" />
                    )}
                    {adding ? 'بستن' : 'دسته جدید'}
                </button>
            </div>
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    className="pr-9"
                    placeholder="جست‌وجو میان دسته‌ها…"
                    aria-label="جست‌وجوی دسته‌بندی"
                />
            </div>
            {selected && (
                <div
                    className="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/5 px-3 py-2 text-sm"
                    aria-live="polite"
                >
                    <span
                        className="flex size-8 items-center justify-center rounded-lg"
                        style={{
                            backgroundColor:
                                (selected.color || '#64748b') + '18',
                            color: selected.color || '#64748b',
                        }}
                    >
                        <SelectedIcon className="size-4" />
                    </span>
                    <span className="font-medium">{selected.name}</span>
                    <Check className="mr-auto size-4 text-primary" />
                </div>
            )}
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                {filtered.map((item) => {
                    const Icon = icons[item.icon || 'shapes'] || Shapes;
                    const active = String(item.id) === value;
                    return (
                        <button
                            key={item.id}
                            type="button"
                            disabled={disabled}
                            onClick={() => onChange(String(item.id))}
                            aria-pressed={active}
                            className={
                                'group flex min-h-14 items-center gap-2 rounded-xl border px-3 py-2 text-right text-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transform-none ' +
                                (active
                                    ? 'border-primary bg-primary/5 ring-1 ring-primary/20'
                                    : 'bg-card')
                            }
                        >
                            <span
                                className="flex size-9 shrink-0 items-center justify-center rounded-lg transition-transform group-hover:scale-105"
                                style={{
                                    backgroundColor:
                                        (item.color || '#64748b') + '18',
                                    color: item.color || '#64748b',
                                }}
                            >
                                <Icon className="size-[18px]" />
                            </span>
                            <span className="min-w-0 flex-1 truncate">
                                {item.name}
                            </span>
                            {active && (
                                <Check className="size-4 shrink-0 text-primary" />
                            )}
                        </button>
                    );
                })}
                {filtered.length === 0 && (
                    <p className="col-span-full rounded-xl border border-dashed p-4 text-center text-xs text-muted-foreground">
                        دسته‌ای با این نام پیدا نشد.
                    </p>
                )}
            </div>
            {adding && (
                <form
                    onSubmit={create}
                    className="space-y-3 rounded-xl border border-dashed bg-muted/20 p-3"
                >
                    <div className="flex items-center justify-between">
                        <p className="text-sm font-semibold">
                            ساخت دسته {type === 'expense' ? 'هزینه' : 'درآمد'}
                        </p>
                        <span className="text-xs text-muted-foreground">
                            بدون خروج از فرم
                        </span>
                    </div>
                    <Input
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        maxLength={120}
                        required
                        placeholder="نام دسته‌بندی جدید"
                    />
                    <div
                        className="flex flex-wrap gap-2"
                        aria-label="انتخاب آیکون"
                    >
                        {iconChoices.map(([name, Icon]) => (
                            <button
                                key={name}
                                type="button"
                                onClick={() => form.setData('icon', name)}
                                aria-label={'انتخاب آیکون ' + name}
                                aria-pressed={form.data.icon === name}
                                className={
                                    'flex size-9 items-center justify-center rounded-lg border transition-colors ' +
                                    (form.data.icon === name
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'hover:bg-muted')
                                }
                            >
                                <Icon className="size-4" />
                            </button>
                        ))}
                    </div>
                    <div
                        className="flex flex-wrap items-center gap-2"
                        aria-label="انتخاب رنگ"
                    >
                        {colors.map((color) => (
                            <button
                                key={color}
                                type="button"
                                onClick={() => form.setData('color', color)}
                                aria-label={'انتخاب رنگ ' + color}
                                aria-pressed={form.data.color === color}
                                className={
                                    'size-7 rounded-full border-2 transition-transform ' +
                                    (form.data.color === color
                                        ? 'scale-110 border-foreground'
                                        : 'border-transparent')
                                }
                                style={{ backgroundColor: color }}
                            />
                        ))}
                    </div>
                    {Object.values(form.errors).length > 0 && (
                        <p role="alert" className="text-xs text-destructive">
                            {Object.values(form.errors).join(' · ')}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.data.name.trim()}
                        >
                            {form.processing
                                ? 'در حال ذخیره…'
                                : 'ساخت و انتخاب دسته'}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setAdding(false)}
                        >
                            انصراف
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}
