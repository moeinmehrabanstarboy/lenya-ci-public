export function normalizeMoneyInput(
    value: string,
    maximumFractionDigits?: number,
    locale?: string,
): string;
export function formatMoneyInput(
    value: string,
    maximumFractionDigits?: number,
    locale?: string,
): string;
export function formatRialAsToman(value: string, locale?: string): string;
export function countMoneyTokens(value: string, locale?: string): number;
export function caretAfterMoneyTokens(
    formattedValue: string,
    tokenCount: number,
    locale?: string,
): number;
