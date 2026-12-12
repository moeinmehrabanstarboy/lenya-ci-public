import { useEffect, useRef, useState } from 'react';
import { ArrowDownRight, Wallet } from 'lucide-react';
import {
    caretAfterMoneyTokens,
    countMoneyTokens,
    formatMoneyInput,
    formatRialAsToman,
    normalizeMoneyInput,
} from '@/lib/money-format';
import { cn } from '@/lib/utils';

type MoneyInputProps = Omit<
    React.ComponentProps<'input'>,
    'type' | 'value' | 'onChange' | 'inputMode' | 'min' | 'max'
> & {
    value: string;
    onValueChange: (value: string) => void;
    currency?: string;
    min?: number | string;
    max?: number | string;
    maximumFractionDigits?: number;
    showTomanEquivalent?: boolean;
    density?: 'comfortable' | 'compact';
    inputClassName?: string;
};

function decimalUnits(value: string): bigint | null {
    const normalized = normalizeMoneyInput(value, 4);
    if (!normalized) return null;

    const [whole = '0', fraction = ''] = normalized.split('.');
    if (!/^\d+$/.test(whole || '0') || fraction.length > 4) return null;

    return BigInt(whole || '0') * 10000n +
        BigInt((fraction + '0000').slice(0, 4));
}

function validationMessage(value: string, min?: number | string, max?: number | string): string {
    if (!value) return '';

    const amount = decimalUnits(value);
    if (amount === null) return 'مبلغ واردشده معتبر نیست.';

    if (min !== undefined && min !== null && min !== '') {
        const minimum = decimalUnits(String(min));
        if (minimum !== null && amount < minimum) {
            return 'مبلغ باید حداقل ' + formatMoneyInput(String(min)) + ' باشد.';
        }
    }

    if (max !== undefined && max !== null && max !== '') {
        const maximum = decimalUnits(String(max));
        if (maximum !== null && amount > maximum) {
            return 'مبلغ از سقف مجاز ' + formatMoneyInput(String(max)) + ' بیشتر است.';
        }
    }

    return '';
}

export function MoneyInput({
    value,
    onValueChange,
    currency,
    min,
    max,
    maximumFractionDigits = 4,
    showTomanEquivalent,
    density = 'comfortable',
    className,
    inputClassName,
    placeholder = 'مثلاً ۱٬۰۰۰٬۰۰۰',
    onFocus,
    onBlur,
    disabled,
    readOnly,
    required,
    ...inputProps
}: MoneyInputProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [focused, setFocused] = useState(false);
    const currencyCode = (currency ?? '').trim().toUpperCase();
    const isRial = currencyCode === 'IRR';
    const shouldShowToman = showTomanEquivalent ?? true;
    const formattedValue = formatMoneyInput(value, maximumFractionDigits);
    const tomanValue = isRial ? formatRialAsToman(value) : '';
    const densityClass = density === 'compact' ? 'money-input-compact' : '';

    useEffect(() => {
        const input = inputRef.current;
        if (input) input.setCustomValidity(validationMessage(value, min, max));
    }, [value, min, max]);

    const handleChange = (event: React.ChangeEvent<HTMLInputElement>) => {
        const input = event.currentTarget;
        const cursor = input.selectionStart ?? input.value.length;
        const semanticCursor = countMoneyTokens(input.value.slice(0, cursor));
        const normalized = normalizeMoneyInput(input.value, maximumFractionDigits);
        const nextDisplay = formatMoneyInput(normalized, maximumFractionDigits);

        onValueChange(normalized);
        input.setCustomValidity(validationMessage(normalized, min, max));

        window.requestAnimationFrame(() => {
            const activeInput = inputRef.current;
            if (!activeInput || document.activeElement !== activeInput) return;

            const nextCursor = caretAfterMoneyTokens(nextDisplay, semanticCursor);
            activeInput.setSelectionRange(nextCursor, nextCursor);
        });
    };

    return (
        <div
            className={cn('money-input-shell', densityClass, className)}
            data-focused={focused ? 'true' : 'false'}
            data-disabled={disabled ? 'true' : 'false'}
        >
            <div className="money-input-heading" dir="rtl">
                <span className="money-input-currency">
                    <Wallet aria-hidden="true" className="size-3.5" />
                    <span>{isRial ? 'ریال' : currencyCode || 'مبلغ'}</span>
                    {currencyCode ? <span className="money-input-currency-code">{currencyCode}</span> : null}
                </span>
                <span className="money-input-hint">جداکنندهٔ سه‌رقمی خودکار</span>
            </div>

            <div className="money-input-control">
                <input
                    {...inputProps}
                    ref={inputRef}
                    type="text"
                    inputMode={maximumFractionDigits > 0 ? 'decimal' : 'numeric'}
                    autoComplete="off"
                    dir="ltr"
                    value={formattedValue}
                    placeholder={placeholder}
                    required={required}
                    disabled={disabled}
                    readOnly={readOnly}
                    aria-label={inputProps['aria-label']}
                    className={cn('money-input-native', inputClassName)}
                    onFocus={(event) => {
                        setFocused(true);
                        onFocus?.(event);
                    }}
                    onBlur={(event) => {
                        setFocused(false);
                        onBlur?.(event);
                    }}
                    onChange={handleChange}
                />
                <span className="money-input-suffix" aria-hidden="true">مبلغ</span>
            </div>

            {shouldShowToman ? (
                <div className="money-input-toman" dir="rtl" aria-live="polite" aria-atomic="true">
                    <div className="money-input-toman-label">
                        <span className="money-input-toman-icon">
                            <ArrowDownRight aria-hidden="true" className="size-3.5" />
                        </span>
                        <span>نمایش به تومان</span>
                    </div>
                    {isRial ? (
                        tomanValue ? (
                            <strong className="money-input-toman-value" dir="auto">
                                {tomanValue} <span>تومان</span>
                            </strong>
                        ) : (
                            <span className="money-input-toman-empty">
                                با وارد کردن مبلغ ریالی، معادل آن اینجا نمایش داده می‌شود.
                            </span>
                        )
                    ) : (
                        <span className="money-input-toman-empty">
                            {currencyCode
                                ? 'معادل تومان فقط برای مبالغ ریالی محاسبه می‌شود.'
                                : 'با تعیین واحد پول، وضعیت نمایش معادل مشخص می‌شود.'}
                        </span>
                    )}
                </div>
            ) : null}
        </div>
    );
}
