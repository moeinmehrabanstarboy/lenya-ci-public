import type { ReactNode } from 'react';
import { CircleDot } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

export type FinanceSelectOption = {
    value: string;
    label: string;
    description?: string;
    metadata?: string;
    icon?: ReactNode;
    tone?: 'slate' | 'sky' | 'emerald' | 'rose' | 'amber' | 'violet';
    disabled?: boolean;
};

type FinanceSelectProps = {
    value: string;
    onValueChange: (value: string) => void;
    options: FinanceSelectOption[];
    placeholder: string;
    menuLabel: string;
    ariaLabel: string;
    emptyLabel?: string;
    placeholderDescription?: string;
    disabled?: boolean;
    required?: boolean;
    ariaDescribedBy?: string;
    density?: 'comfortable' | 'compact';
    className?: string;
};

const toneClasses: Record<NonNullable<FinanceSelectOption['tone']>, string> = {
    slate: 'bg-muted text-muted-foreground',
    sky: 'bg-sky-500/10 text-sky-600',
    emerald: 'bg-emerald-500/10 text-emerald-600',
    rose: 'bg-rose-500/10 text-rose-600',
    amber: 'bg-amber-500/10 text-amber-600',
    violet: 'bg-violet-500/10 text-violet-600',
};

export function FinanceSelect({
    value,
    onValueChange,
    options,
    placeholder,
    menuLabel,
    ariaLabel,
    emptyLabel = 'گزینه‌ای برای انتخاب وجود ندارد.',
    placeholderDescription = 'برای مشاهده گزینه‌ها انتخاب کنید.',
    disabled = false,
    required = false,
    ariaDescribedBy,
    density = 'compact',
    className,
}: FinanceSelectProps) {
    const selected = options.find((option) => option.value === value);
    const compact = density === 'compact';
    const triggerClass = compact
        ? 'h-12 rounded-xl px-3 py-2'
        : 'h-[84px] rounded-2xl px-4 py-3';

    return (
        <Select
            dir="rtl"
            value={value || undefined}
            onValueChange={onValueChange}
            disabled={disabled}
            required={required}
        >
            <SelectTrigger
                aria-label={ariaLabel}
                aria-describedby={ariaDescribedBy}
                className={cn(
                    'w-full min-w-0 border-border/70 bg-gradient-to-l from-background to-muted/40 text-right shadow-sm transition-[border-color,box-shadow,background-color] duration-200 outline-none hover:border-primary/40 hover:shadow-md focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20 disabled:cursor-not-allowed disabled:opacity-60',
                    triggerClass,
                    className,
                )}
            >
                <span className="flex min-w-0 flex-1 items-center gap-3 text-right">
                    <span
                        className={cn(
                            'grid shrink-0 place-items-center rounded-xl',
                            compact ? 'size-9' : 'size-11',
                            toneClasses[selected?.tone ?? 'slate'],
                        )}
                    >
                        {selected?.icon ?? (
                            <CircleDot
                                className={compact ? 'size-4' : 'size-5'}
                            />
                        )}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-semibold">
                            {selected?.label ?? placeholder}
                        </span>
                        <span className="mt-0.5 block truncate text-[11px] font-normal text-muted-foreground">
                            {selected?.description ?? placeholderDescription}
                        </span>
                    </span>
                    {selected?.metadata ? (
                        <span className="shrink-0 rounded-full border border-border/70 bg-background/80 px-2.5 py-1 text-[10px] font-semibold text-muted-foreground tabular-nums">
                            {selected.metadata}
                        </span>
                    ) : null}
                </span>
            </SelectTrigger>
            <SelectContent
                align="start"
                sideOffset={8}
                className="max-w-[calc(100vw-2rem)] rounded-2xl border-border/70 bg-popover/95 p-1.5 shadow-xl ring-1 ring-border/50 backdrop-blur-xl"
            >
                <SelectGroup>
                    <SelectLabel className="px-3 py-2 text-[11px] font-semibold text-muted-foreground">
                        {menuLabel}
                    </SelectLabel>
                    {options.length > 0 ? (
                        options.map((option) => (
                            <SelectItem
                                key={option.value}
                                value={option.value}
                                disabled={option.disabled}
                                className="min-h-14 rounded-xl px-3 py-2.5 pr-9 text-right transition-colors duration-150 focus:bg-accent/70 focus:text-accent-foreground data-[state=checked]:bg-primary/10 data-[state=checked]:text-foreground"
                            >
                                <span className="flex w-full min-w-0 items-center gap-3">
                                    <span
                                        className={cn(
                                            'grid size-9 shrink-0 place-items-center rounded-xl',
                                            toneClasses[option.tone ?? 'slate'],
                                        )}
                                    >
                                        {option.icon ?? (
                                            <CircleDot className="size-4" />
                                        )}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-semibold">
                                            {option.label}
                                        </span>
                                        {option.description ? (
                                            <span className="mt-0.5 block text-[11px] font-normal text-muted-foreground">
                                                {option.description}
                                            </span>
                                        ) : null}
                                    </span>
                                    {option.metadata ? (
                                        <span className="shrink-0 rounded-full bg-muted px-2 py-1 text-[10px] font-medium text-muted-foreground tabular-nums">
                                            {option.metadata}
                                        </span>
                                    ) : null}
                                </span>
                            </SelectItem>
                        ))
                    ) : (
                        <SelectItem
                            value="__finance-no-options__"
                            disabled
                            className="min-h-12 rounded-xl px-3 py-2 text-right text-xs text-muted-foreground"
                        >
                            {emptyLabel}
                        </SelectItem>
                    )}
                </SelectGroup>
            </SelectContent>
        </Select>
    );
}
