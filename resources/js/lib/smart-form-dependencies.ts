import type {
    SmartFormFieldKey,
    SmartFormSchema,
} from '@/lib/smart-form-validation';

/**
 * Return the changed field and any fields whose cross-field rules depend on it.
 * This keeps field-level validation focused while preventing stale errors on
 * related fields such as date ranges and confirmation inputs.
 */
export function getSmartFormFieldsAffectedByChange<
    T extends Record<string, unknown>,
>(
    schema: SmartFormSchema<T>,
    changedField: SmartFormFieldKey<T>,
): SmartFormFieldKey<T>[] {
    return (Object.keys(schema) as SmartFormFieldKey<T>[]).filter((field) => {
        if (field === changedField) {
            return true;
        }

        const rule = schema[field];

        return (
            rule?.afterOrEqual === changedField ||
            rule?.equals === changedField ||
            rule?.differentFrom === changedField
        );
    });
}
