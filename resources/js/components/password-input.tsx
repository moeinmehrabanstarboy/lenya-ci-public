import { usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { cn } from '@/lib/utils';

export default function PasswordInput({
    className,
    ref,
    showPasswordLabel,
    hidePasswordLabel,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
    ref?: Ref<HTMLInputElement>;
    showPasswordLabel?: string;
    hidePasswordLabel?: string;
}) {
    const locale = normalizeLocale(
        usePage<{ locale?: string }>().props.locale,
    );
    const localizedShowPasswordLabel =
        showPasswordLabel ?? translate(locale, 'security.password.show');
    const localizedHidePasswordLabel =
        hidePasswordLabel ?? translate(locale, 'security.password.hide');
    const [showPassword, setShowPassword] = useState(false);

    return (
        <div className="relative">
            <Input
                type={showPassword ? 'text' : 'password'}
                className={cn('pe-12', className)}
                ref={ref}
                {...props}
            />
            <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                className="absolute inset-y-0 end-0 flex min-h-11 min-w-11 items-center justify-center rounded-e-xl px-3 text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                aria-label={
                    showPassword
                        ? localizedHidePasswordLabel
                        : localizedShowPasswordLabel
                }
                aria-pressed={showPassword}
            >
                {showPassword ? (
                    <EyeOff className="size-4" />
                ) : (
                    <Eye className="size-4" />
                )}
            </button>
        </div>
    );
}
