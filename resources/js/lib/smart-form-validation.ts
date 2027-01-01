import { translate } from '@/lib/locale';

export type SmartFormFieldRule = {
    label?: string;
    type?: 'string' | 'email' | 'phone' | 'number' | 'date';
    required?: boolean;
    integer?: boolean;
    maxIntegerDigits?: number;
    decimalPlaces?: number;
    minLength?: number;
    maxLength?: number;
    min?: number;
    max?: number;
    minItems?: number;
    maxItems?: number;
    maxItemLength?: number;
    uniqueBy?: string;
    afterOrEqual?: string;
    equals?: string;
    differentFrom?: string;
};

export type SmartFormFieldKey<T extends Record<string, unknown>> = Extract<
    keyof T,
    string
>;

export type SmartFormSchema<T extends Record<string, unknown>> = Partial<
    Record<SmartFormFieldKey<T>, SmartFormFieldRule>
>;

export type SmartFormErrors<T extends Record<string, unknown>> = Partial<
    Record<SmartFormFieldKey<T>, string>
> &
    Record<string, string | undefined>;

function normalizeDigits(value: string): string {
    return value.replace(/[۰-۹٠-٩]/g, (digit) => {
        const code = digit.charCodeAt(0);
        const ascii = code >= 0x06f0 ? code - 0x06f0 : code - 0x0660;
        return String.fromCharCode(0x30 + ascii);
    });
}

function isEmpty(value: unknown): boolean {
    return (
        value === null ||
        value === undefined ||
        (typeof value === 'string' && value.trim() === '') ||
        (Array.isArray(value) && value.length === 0)
    );
}

function formatRuleMessage(
    locale: string,
    key: string,
    params: Record<string, string | number> = {},
): string {
    return translate(locale, 'forms.validation.' + key, params);
}

/**
 * Shared client-side validation that mirrors common server rules.
 * Server validation remains authoritative; this layer provides earlier,
 * field-level feedback and never replaces authorization or backend checks.
 */
export function validateSmartForm<T extends Record<string, unknown>>(
    values: T,
    schema: SmartFormSchema<T>,
    locale: string,
    onlyField?: SmartFormFieldKey<T>,
): SmartFormErrors<T> {
    // Use a mutable string-keyed accumulator while constructing errors. The
    // public return type remains constrained to the schema's known keys.
    const errors: Record<string, string | undefined> = {};
    const fields: SmartFormFieldKey<T>[] =
        onlyField === undefined
            ? (Object.keys(schema) as SmartFormFieldKey<T>[])
            : [onlyField];

    for (const field of fields) {
        if (!Object.prototype.hasOwnProperty.call(values, field)) {
            continue;
        }

        const rule = schema[field];
        if (!rule) continue;

        const value = values[field];
        const empty = isEmpty(value);
        const label = rule.label ?? String(field);

        if (empty) {
            if (rule.required) {
                errors[field] = formatRuleMessage(locale, 'required', {
                    field: label,
                });
            }

            continue;
        }

        if (Array.isArray(value)) {
            if (rule.minItems !== undefined && value.length < rule.minItems) {
                errors[field] = formatRuleMessage(locale, 'minItems', {
                    field: label,
                    min: rule.minItems,
                });
                continue;
            }

            if (rule.maxItems !== undefined && value.length > rule.maxItems) {
                errors[field] = formatRuleMessage(locale, 'maxItems', {
                    field: label,
                    max: rule.maxItems,
                });
                continue;
            }

            if (
                rule.maxItemLength !== undefined &&
                value.some(
                    (item) =>
                        typeof item === 'string' &&
                        item.length > rule.maxItemLength!,
                )
            ) {
                errors[field] = formatRuleMessage(locale, 'maxItemLength', {
                    field: label,
                    max: rule.maxItemLength,
                });
                continue;
            }

            if (rule.uniqueBy) {
                const seen = new Set<string>();
                const containsDuplicate = value.some((item) => {
                    const itemValue =
                        item && typeof item === 'object'
                            ? (item as Record<string, unknown>)[rule.uniqueBy!]
                            : item;
                    if (
                        itemValue === null ||
                        itemValue === undefined ||
                        String(itemValue).trim() === ''
                    ) {
                        return false;
                    }

                    const normalized = String(itemValue);
                    if (seen.has(normalized)) return true;
                    seen.add(normalized);
                    return false;
                });

                if (containsDuplicate) {
                    errors[field] = formatRuleMessage(locale, 'uniqueItems', {
                        field: label,
                    });
                    continue;
                }
            }

            continue;
        }

        const text = String(value).trim();
        const normalizedText = normalizeDigits(text);

        if (
            rule.type === 'email' &&
            !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(text)
        ) {
            errors[field] = formatRuleMessage(locale, 'email', {
                field: label,
            });
            continue;
        }

        if (
            rule.type === 'phone' &&
            (!/^[+\d][\d\s().-]*$/.test(normalizedText) ||
                normalizedText.replace(/\D/g, '').length < 7 ||
                normalizedText.replace(/\D/g, '').length > 15)
        ) {
            errors[field] = formatRuleMessage(locale, 'phone', {
                field: label,
            });
            continue;
        }

        if (rule.type === 'number') {
            const numeric = Number(normalizedText);

            if (
                !Number.isFinite(numeric) ||
                (rule.integer && !Number.isInteger(numeric))
            ) {
                errors[field] = formatRuleMessage(locale, 'number', {
                    field: label,
                });
                continue;
            }

            if (
                rule.maxIntegerDigits !== undefined ||
                rule.decimalPlaces !== undefined
            ) {
                const decimalParts = normalizedText.match(
                    /^([0-9]+)(?:\.([0-9]+))?$/,
                );
                const integerDigits = decimalParts?.[1].length ?? 0;
                const decimalDigits = decimalParts?.[2]?.length ?? 0;
                if (
                    !decimalParts ||
                    (rule.maxIntegerDigits !== undefined &&
                        integerDigits > rule.maxIntegerDigits) ||
                    (rule.decimalPlaces !== undefined &&
                        decimalDigits > rule.decimalPlaces)
                ) {
                    errors[field] = formatRuleMessage(locale, 'decimal', {
                        field: label,
                        maxIntegerDigits: rule.maxIntegerDigits ?? '—',
                        decimalPlaces: rule.decimalPlaces ?? '—',
                    });
                    continue;
                }
            }

            if (rule.min !== undefined && numeric < rule.min) {
                errors[field] = formatRuleMessage(locale, 'min', {
                    field: label,
                    min: rule.min,
                });
                continue;
            }

            if (rule.max !== undefined && numeric > rule.max) {
                errors[field] = formatRuleMessage(locale, 'max', {
                    field: label,
                    max: rule.max,
                });
                continue;
            }
        }

        if (rule.type === 'date') {
            const parsedDate = Date.parse(normalizedText);
            if (!Number.isFinite(parsedDate)) {
                errors[field] = formatRuleMessage(locale, 'date', {
                    field: label,
                });
                continue;
            }
        }

        if (rule.minLength !== undefined && text.length < rule.minLength) {
            errors[field] = formatRuleMessage(locale, 'minLength', {
                field: label,
                min: rule.minLength,
            });
            continue;
        }

        if (rule.maxLength !== undefined && text.length > rule.maxLength) {
            errors[field] = formatRuleMessage(locale, 'maxLength', {
                field: label,
                max: rule.maxLength,
            });
            continue;
        }

        if (rule.afterOrEqual) {
            const otherValue =
                values[rule.afterOrEqual as SmartFormFieldKey<T>];
            if (
                !isEmpty(otherValue) &&
                Date.parse(normalizedText) <
                    Date.parse(normalizeDigits(String(otherValue)))
            ) {
                errors[field] = formatRuleMessage(locale, 'afterOrEqual', {
                    field: label,
                    other:
                        schema[rule.afterOrEqual as SmartFormFieldKey<T>]
                            ?.label ?? rule.afterOrEqual,
                });
                continue;
            }
        }

        if (rule.equals) {
            const otherValue = values[rule.equals as SmartFormFieldKey<T>];
            if (String(value) !== String(otherValue)) {
                errors[field] = formatRuleMessage(locale, 'matches', {
                    field: label,
                    other:
                        schema[rule.equals as SmartFormFieldKey<T>]?.label ??
                        rule.equals,
                });
                continue;
            }
        }

        if (rule.differentFrom) {
            const otherValue =
                values[rule.differentFrom as SmartFormFieldKey<T>];
            if (String(value) === String(otherValue)) {
                errors[field] = formatRuleMessage(locale, 'different', {
                    field: label,
                    other:
                        schema[rule.differentFrom as SmartFormFieldKey<T>]
                            ?.label ?? rule.differentFrom,
                });
            }
        }
    }

    return errors as SmartFormErrors<T>;
}
