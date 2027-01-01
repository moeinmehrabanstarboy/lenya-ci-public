import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { normalizeLocale, translate } from '@/lib/locale';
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

function validationMessage(value: string, min?: number | string, max?: number | string, locale = 'fa'): string {
    const t = (key: string, replacements?: Readonly<Record<string, string | number>>) =>
        translate(locale, 'moneyInput.error.' + key, replacements);
    if (!value) return '';

    const amount = decimalUnits(value);
    if (amount === null) return t('invalid');

    if (min !== undefined && min !== null && min !== '') {
        const minimum = decimalUnits(String(min));
        if (minimum !== null && amount < minimum) {
            return t('minimum', { amount: formatMoneyInput(String(min), 4, locale) });
        }
    }

    if (max !== undefined && max !== null && max !== '') {
        const maximum = decimalUnits(String(max));
        if (maximum !== null && amount > maximum) {
            return t('maximum', { amount: formatMoneyInput(String(max), 4, locale) });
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
    placeholder,
    onFocus,
    onBlur,
    disabled,
    readOnly,
    required,
    ...inputProps
}: MoneyInputProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const t = (key: string, replacements?: Readonly<Record<string, string | number>>) =>
        translate(locale, 'moneyInput.' + key, replacements);
    const [focused, setFocused] = useState(false);
    const currencyCode = (currency ?? '').trim().toUpperCase();
    const isRial = currencyCode === 'IRR';
    const shouldShowToman = showTomanEquivalent ?? true;
    const formattedValue = formatMoneyInput(value, maximumFractionDigits, locale);
    const tomanValue = isRial ? formatRialAsToman(value, locale) : '';
    const densityClass = density === 'compact' ? 'money-input-compact' : '';

    useEffect(() => {
        const input = inputRef.current;
        if (input) input.setCustomValidity(validationMessage(value, min, max, locale));
    }, [value, min, max, locale]);

    const handleChange = (event: React.ChangeEvent<HTMLInputElement>) => {
        const input = event.currentTarget;
        const cursor = input.selectionStart ?? input.value.length;
        const semanticCursor = countMoneyTokens(input.value.slice(0, cursor), locale);
        const normalized = normalizeMoneyInput(input.value, maximumFractionDigits, locale);
        const nextDisplay = formatMoneyInput(normalized, maximumFractionDigits, locale);

        onValueChange(normalized);
        input.setCustomValidity(validationMessage(normalized, min, max, locale));

        window.requestAnimationFrame(() => {
            const activeInput = inputRef.current;
            if (!activeInput || document.activeElement !== activeInput) return;

            const nextCursor = caretAfterMoneyTokens(nextDisplay, semanticCursor, locale);
            activeInput.setSelectionRange(nextCursor, nextCursor);
        });
    };

    return (
        <div
            className={cn('money-input-shell', densityClass, className)}
            data-focused={focused ? 'true' : 'false'}
            data-disabled={disabled ? 'true' : 'false'}
        >
            <div className="money-input-heading" dir={locale === 'fa' ? 'rtl' : 'ltr'} lang={locale}>
                <span className="money-input-currency">
                    <Wallet aria-hidden="true" className="size-3.5" />
                    <span>{isRial ? t('currency.rial') : currencyCode || t('currency.amount')}</span>
                    {currencyCode ? <span className="money-input-currency-code">{currencyCode}</span> : null}
                </span>
                <span className="money-input-hint">{t('helper')}</span>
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
                    placeholder={placeholder ?? t('placeholder')}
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
                <span className="money-input-suffix" aria-hidden="true">{t('suffix')}</span>
            </div>

            {shouldShowToman ? (
                <div className="money-input-toman" dir={locale === 'fa' ? 'rtl' : 'ltr'} lang={locale} aria-live="polite" aria-atomic="true">
                    <div className="money-input-toman-label">
                        <span className="money-input-toman-icon">
                            <ArrowDownRight aria-hidden="true" className="size-3.5" />
                        </span>
                        <span>{t('toman.title')}</span>
                    </div>
                    {isRial ? (
                        tomanValue ? (
                            <strong className="money-input-toman-value" dir="auto">
                                {tomanValue} <span>{t('toman.unit')}</span>
                            </strong>
                        ) : (
                            <span className="money-input-toman-empty">
                                {t('toman.rialEmpty')}
                            </span>
                        )
                    ) : (
                        <span className="money-input-toman-empty">
                            {currencyCode
                                ? t('toman.onlyRial')
                                : t('toman.noCurrency')}
                        </span>
                    )}
                </div>
            ) : null}
        </div>
    );
}
