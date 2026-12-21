export type PersianDateParts = {
    year: number;
    month: number;
    day: number;
};

export function toLatinDigits(value: string | number): string;
export function toPersianDigits(value: string | number): string;
export function gregorianToPersianParts(
    value: string | Date,
): PersianDateParts | null;
export function persianToGregorianDate(
    year: number,
    month: number,
    day: number,
): string | null;
export function daysInPersianMonth(year: number, month: number): number;
export function parsePersianDateInput(value: string): string | null;
export function formatPersianDateInput(gregorianDate: string): string;
export function getTehranTodayGregorianDate(now?: Date): string;
export function getTehranNowDateTime(now?: Date): string;
export function getTehranTodayPersianParts(now?: Date): PersianDateParts | null;
export function normalizeTimeInput(value: string): string | null;
export function formatPersianTimeInput(value: string): string;
export function formatPersianDate(
    value: string | Date | null | undefined,
    timeZone?: string,
    locale?: string,
): string;
export function formatPersianDateTime(
    value: string | Date | null | undefined,
    timeZone?: string,
    locale?: string,
): string;
