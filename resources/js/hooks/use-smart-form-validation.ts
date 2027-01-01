import { useCallback, useState } from 'react';

import { getSmartFormFieldsAffectedByChange } from '@/lib/smart-form-dependencies';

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

            const affectedFields = getSmartFormFieldsAffectedByChange(
                schema,
                field,
            );
            const affectedErrors: SmartFormErrors<T> = {};

            for (const affectedField of affectedFields) {
                Object.assign(
                    affectedErrors,
                    validateSmartForm(values, schema, locale, affectedField),
                );
            }

            setErrors((current) => {
                const next = { ...current };

                for (const affectedField of affectedFields) {
                    const message = affectedErrors[affectedField];
                    if (message) next[affectedField] = message;
                    else delete next[affectedField];
                }

                return next;
            });

            return !affectedErrors[field];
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
