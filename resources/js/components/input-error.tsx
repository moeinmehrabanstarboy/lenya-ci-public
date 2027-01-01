import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            role="status"
            aria-live="polite"
            aria-atomic="true"
            {...props}
            className={cn('lenya-input-error text-sm', className)}
        >
            {message}
        </p>
    ) : null;
}
