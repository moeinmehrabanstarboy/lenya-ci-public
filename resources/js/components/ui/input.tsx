import * as React from 'react';

import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { cn } from '@/lib/utils';

const inputClassName =
    "border-input file:text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground flex h-9 min-h-11 w-full min-w-0 rounded-md border bg-transparent px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive";

function Input({ className, type, ...props }: React.ComponentProps<'input'>) {
    const classes = cn(inputClassName, className);

    if (
        type === 'date' ||
        type === 'datetime-local' ||
        type === 'time'
    ) {
        return (
            <PersianDateInput
                type={type as 'date' | 'datetime-local' | 'time'}
                className={classes}
                {...props}
            />
        );
    }

    return (
        <input
            type={type}
            data-slot="input"
            className={classes}
            {...props}
        />
    );
}

export { Input };
