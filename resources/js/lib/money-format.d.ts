export function normalizeMoneyInput(
    value: string,
    maximumFractionDigits?: number,
): string;
export function formatMoneyInput(
    value: string,
    maximumFractionDigits?: number,
): string;
export function formatRialAsToman(value: string): string;
export function countMoneyTokens(value: string): number;
export function caretAfterMoneyTokens(
    formattedValue: string,
    tokenCount: number,
): number;
