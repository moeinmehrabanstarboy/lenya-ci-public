import { router, usePage } from '@inertiajs/react';
import { useId, useMemo, useState } from 'react';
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
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { normalizeLocale, translate } from '@/lib/locale';

type PickerPageProps = { locale?: string };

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

export const financialCategoryIconChoices = [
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

export const financialCategoryColors = [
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

const colorKeys: Record<string, string> = {
    '#0F766E': 'teal',
    '#D97706': 'amber',
    '#2563EB': 'blue',
    '#E11D48': 'rose',
    '#7C3AED': 'violet',
    '#0891B2': 'cyan',
    '#059669': 'green',
    '#DB2777': 'pink',
    '#64748B': 'slate',
};

export function FinancialCategoryPicker({
    categories,
    type,
    value,
    onChange,
    createUrl,
    canCreate = false,
    disabled = false,
    id,
    ariaLabel,
    ariaInvalid = false,
    ariaDescribedBy,
    onBlur,
    label,
}: {
    categories: FinancialCategoryOption[];
    type: 'income' | 'expense';
    value: string;
    onChange: (value: string) => void;
    createUrl?: string;
    canCreate?: boolean;
    disabled?: boolean;
    id?: string;
    ariaLabel?: string;
    ariaInvalid?: boolean;
    ariaDescribedBy?: string;
    onBlur?: () => void;
    label?: string;
}) {
    const [search, setSearch] = useState('');
    const [showCreate, setShowCreate] = useState(false);
    const [newCategoryName, setNewCategoryName] = useState('');
    const [newCategoryIcon, setNewCategoryIcon] = useState('shapes');
    const [newCategoryColor, setNewCategoryColor] = useState('#64748b');
    const [createError, setCreateError] = useState('');
    const [creating, setCreating] = useState(false);
    const createFormId = useId();
    const { props } = usePage<PickerPageProps>();
    const locale = normalizeLocale(props.locale);
    const validation = useSmartFormValidation(
        { name: newCategoryName, type },
        {
            name: {
                label: translate(locale, 'forms.field.categoryName'),
                required: true,
                maxLength: 120,
            },
            type: {
                label: translate(locale, 'forms.field.categoryType'),
                required: true,
            },
        },
        locale,
    );
    const filtered = useMemo(
        () =>
            categories.filter(
                (item) =>
                    item.type === type &&
                    item.name
                        .toLocaleLowerCase(locale)
                        .includes(search.trim().toLocaleLowerCase(locale)),
            ),
        [categories, type, search, locale],
    );
    const selected = categories.find((item) => String(item.id) === value);
    const SelectedIcon = selected
        ? icons[selected.icon || 'shapes'] || Shapes
        : Shapes;
    const createNameInputId = createFormId + '-name';
    const createNameErrorId = createFormId + '-name-error';

    function submitCreateCategory(): void {
        const name = newCategoryName.trim();
        if (!createUrl || !canCreate || creating) return;

        if (!validation.validate()) {
            setCreateError(translate(locale, 'forms.validation.summary'));
            window.requestAnimationFrame(() => {
                document.getElementById(createNameInputId)?.focus();
            });
            return;
        }

        router.post(
            createUrl,
            {
                type,
                name,
                icon: newCategoryIcon,
                color: newCategoryColor,
            },
            {
                preserveScroll: true,
                onStart: () => setCreating(true),
                onSuccess: () => {
                    setShowCreate(false);
                    setNewCategoryName('');
                    setNewCategoryIcon('shapes');
                    setNewCategoryColor('#64748b');
                    setCreateError('');
                    validation.clearErrors();
                    setSearch('');
                },
                onError: (errors) => {
                    setCreateError(
                        errors.name ||
                            errors.type ||
                            translate(locale, 'forms.validation.summary'),
                    );
                },
                onFinish: () => setCreating(false),
            },
        );
    }

    return (
        <div
            id={id}
            className="space-y-2"
            role="group"
            aria-label={ariaLabel}
            aria-invalid={ariaInvalid || undefined}
            aria-describedby={ariaDescribedBy}
            tabIndex={ariaInvalid ? -1 : undefined}
            onBlurCapture={(event) => {
                const nextTarget = event.relatedTarget;
                if (
                    !(nextTarget instanceof Node) ||
                    !event.currentTarget.contains(nextTarget)
                ) {
                    onBlur?.();
                }
            }}
        >
            <div className="flex items-center justify-between gap-2">
                <span className="text-sm font-medium">
                    {label ??
                        translate(
                            locale,
                            type === 'expense'
                                ? 'financialCategoryPicker.expense'
                                : 'financialCategoryPicker.income',
                        )}
                </span>
                {canCreate && createUrl && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={disabled || creating}
                        aria-expanded={showCreate}
                        aria-controls={createFormId}
                        onClick={() => {
                            setShowCreate((current) => !current);
                            setCreateError('');
                            validation.clearErrors();
                        }}
                    >
                        <Plus className="ml-1 size-4" />
                        {translate(
                            locale,
                            showCreate
                                ? 'financialCategoryPicker.close'
                                : 'financialCategoryPicker.add',
                        )}
                    </Button>
                )}
            </div>
            {showCreate && canCreate && createUrl && (
                <div
                    id={createFormId}
                    role="group"
                    aria-label={translate(locale, 'forms.field.categoryName')}
                    className="space-y-3 rounded-xl border border-dashed bg-muted/20 p-3"
                >
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Input
                            id={createNameInputId}
                            autoFocus
                            value={newCategoryName}
                            onChange={(event) => {
                                setNewCategoryName(event.target.value);
                                setCreateError('');
                                validation.clearFieldError('name');
                            }}
                            onBlur={() => validation.validateField('name')}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    submitCreateCategory();
                                }
                            }}
                            maxLength={120}
                            disabled={disabled || creating}
                            aria-label={translate(
                                locale,
                                'forms.field.categoryName',
                            )}
                            aria-required="true"
                            aria-invalid={Boolean(
                                validation.errors.name || createError,
                            )}
                            aria-describedby={
                                validation.errors.name || createError
                                    ? createNameErrorId
                                    : undefined
                            }
                            placeholder={translate(
                                locale,
                                'forms.field.categoryName',
                            )}
                        />
                        <Button
                            type="button"
                            size="sm"
                            onClick={submitCreateCategory}
                            disabled={disabled || creating}
                        >
                            {creating
                                ? translate(
                                      locale,
                                      'financialCategoryPicker.saving',
                                  )
                                : translate(
                                      locale,
                                      'financialCategoryPicker.save',
                                  )}
                        </Button>
                    </div>
                    <div className="space-y-2">
                        <span className="text-xs font-medium text-muted-foreground">
                            {translate(
                                locale,
                                'financialCategoryPicker.chooseIcon',
                            )}
                        </span>
                        <div className="flex flex-wrap gap-1.5">
                            {financialCategoryIconChoices.map(
                                ([iconName, Icon]) => (
                                    <button
                                        key={iconName}
                                        type="button"
                                        disabled={disabled || creating}
                                        aria-label={translate(
                                            locale,
                                            'financialCategoryPicker.icon.' +
                                                iconName,
                                        )}
                                        aria-pressed={
                                            newCategoryIcon === iconName
                                        }
                                        onClick={() =>
                                            setNewCategoryIcon(iconName)
                                        }
                                        className={
                                            'flex size-9 items-center justify-center rounded-lg border transition-colors focus-visible:ring-2 focus-visible:ring-ring ' +
                                            (newCategoryIcon === iconName
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : 'bg-background hover:border-primary/40')
                                        }
                                    >
                                        <Icon className="size-4" />
                                    </button>
                                ),
                            )}
                        </div>
                    </div>
                    <div className="space-y-2">
                        <span className="text-xs font-medium text-muted-foreground">
                            {translate(
                                locale,
                                'financialCategoryPicker.chooseColor',
                            )}
                        </span>
                        <div className="flex flex-wrap gap-2">
                            {financialCategoryColors.map((color) => (
                                <button
                                    key={color}
                                    type="button"
                                    disabled={disabled || creating}
                                    aria-label={translate(
                                        locale,
                                        'financialCategoryPicker.color.' +
                                            colorKeys[color],
                                    )}
                                    aria-pressed={newCategoryColor === color}
                                    onClick={() => setNewCategoryColor(color)}
                                    className={
                                        'size-7 rounded-full border-2 transition-transform focus-visible:ring-2 focus-visible:ring-ring ' +
                                        (newCategoryColor === color
                                            ? 'scale-110 border-foreground'
                                            : 'border-transparent')
                                    }
                                    style={{ backgroundColor: color }}
                                />
                            ))}
                        </div>
                    </div>
                    <InputError
                        id={createNameErrorId}
                        role="alert"
                        className="text-xs"
                        message={validation.errors.name ?? createError}
                    />
                </div>
            )}
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    className="pr-9"
                    placeholder={translate(
                        locale,
                        'financialCategoryPicker.searchPlaceholder',
                    )}
                    aria-label={translate(
                        locale,
                        'financialCategoryPicker.search',
                    )}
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
                        {translate(locale, 'financialCategoryPicker.empty')}
                    </p>
                )}
            </div>
        </div>
    );
}
