import { useCallback, useState } from 'react';

import {
    validateSmartForm,
    type SmartFormErrors,
    type SmartFormFieldKey,
    type SmartFormSchema,
} from '@/lib/smart-form-validation';

export function useSmartFormValidation<T extends Record<string, unknown>>(
    values: T,
    schema: SmartFormSchema<T>,
    locale: string,
) {
    const [errors, setErrors] = useState<SmartFormErrors<T>>({});

    const validate = useCallback((): boolean => {
        const nextErrors = validateSmartForm(values, schema, locale);
        setErrors(nextErrors);
        return Object.keys(nextErrors).length === 0;
    }, [locale, schema, values]);

    const isKnownField = useCallback(
        (field: string): field is SmartFormFieldKey<T> =>
            Object.prototype.hasOwnProperty.call(schema, field) &&
            Object.prototype.hasOwnProperty.call(values, field),
        [schema, values],
    );

    const validateField = useCallback(
        (field: string): boolean => {
            if (!isKnownField(field)) return false;

            const nextErrors = validateSmartForm(values, schema, locale, field);
            const message = nextErrors[field];

            setErrors((current) => {
                const next = { ...current };
                if (message) next[field] = message;
                else delete next[field];
                return next;
            });

            return !message;
        },
        [isKnownField, locale, schema, values],
    );

    const clearFieldError = useCallback((field: string) => {
        setErrors((current) => {
            if (!Object.prototype.hasOwnProperty.call(current, field)) {
                return current;
            }

            const next = { ...current };
            delete next[field];
            return next;
        });
    }, []);

    const clearErrors = useCallback(() => setErrors({}), []);

    return {
        errors,
        validate,
        validateField,
        clearFieldError,
        clearErrors,
    };
}
