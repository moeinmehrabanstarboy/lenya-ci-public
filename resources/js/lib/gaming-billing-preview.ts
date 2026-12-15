type RoundingMode = 'half_up' | 'half_even' | 'down' | 'up';

export type GamingBillingSnapshot = {
    rateAmount: string | null;
    billingUnitMinutes: number | null;
    /** Historical field retained in snapshots; exact elapsed billing has no minimum-unit floor. */
    minimumUnits?: number | null;
    packageMinutes: number | null;
    packagePrice: string | null;
};

const SCALE = 10_000n;

function parseAmountUnits(value: string): bigint | null {
    const match = /^(0|[1-9][0-9]{0,15})(?:\\.([0-9]{1,4}))?$/.exec(
        value.trim(),
    );
    if (!match) return null;
    return BigInt(match[1]) * SCALE + BigInt((match[2] ?? '').padEnd(4, '0'));
}

function formatAmountUnits(value: bigint): string {
    return (
        (value / SCALE).toString() +
        '.' +
        (value % SCALE).toString().padStart(4, '0')
    );
}

function shouldRoundUp(
    quotient: bigint,
    remainder: bigint,
    divisor: bigint,
    mode: RoundingMode,
): boolean {
    if (remainder === 0n || mode === 'down') return false;
    if (mode === 'up') return true;
    const doubled = remainder * 2n;
    if (mode === 'half_even') {
        return (
            doubled > divisor || (doubled === divisor && quotient % 2n === 1n)
        );
    }
    return doubled >= divisor;
}

function normalizeAmount(
    amount: bigint,
    precision: number,
    mode: RoundingMode,
): string {
    const safePrecision = Math.max(0, Math.min(4, Math.trunc(precision)));
    const divisor = 10n ** BigInt(4 - safePrecision);
    let quotient = amount / divisor;
    if (shouldRoundUp(quotient, amount % divisor, divisor, mode))
        quotient += 1n;
    return formatAmountUnits(quotient * divisor);
}

function prorateCurrencyAmount(
    unitAmount: string,
    elapsedSeconds: number,
    unitSeconds: number,
    precision: number,
    mode: RoundingMode,
): string | null {
    const amountUnits = parseAmountUnits(unitAmount);
    if (
        amountUnits === null ||
        !Number.isFinite(elapsedSeconds) ||
        !Number.isFinite(unitSeconds) ||
        unitSeconds < 1
    ) {
        return null;
    }

    const elapsed = BigInt(Math.max(0, Math.floor(elapsedSeconds)));
    if (elapsed === 0n) return '0.0000';

    const safePrecision = Math.max(0, Math.min(4, Math.trunc(precision)));
    const divisor =
        BigInt(Math.max(1, Math.trunc(unitSeconds))) *
        10n ** BigInt(4 - safePrecision);
    const numerator = amountUnits * elapsed;
    let quotient = numerator / divisor;

    if (shouldRoundUp(quotient, numerator % divisor, divisor, mode)) {
        quotient += 1n;
    }

    return formatAmountUnits(
        quotient * 10n ** BigInt(4 - safePrecision),
    );
}

export function estimateLiveGamingCharge(
    elapsedSeconds: number,
    billing: GamingBillingSnapshot | null,
    precision: number,
    roundingMode: RoundingMode,
): string | null {
    if (!billing || !Number.isFinite(elapsedSeconds)) return null;

    const elapsed = Math.max(0, Math.floor(elapsedSeconds));
    const unitSeconds = Math.max(
        60,
        Math.trunc(billing.billingUnitMinutes ?? 0) * 60,
    );

    if (billing.packageMinutes !== null && billing.packagePrice !== null) {
        const packagePrice = parseAmountUnits(billing.packagePrice);
        if (packagePrice === null) return null;

        const includedSeconds = Math.max(
            60,
            Math.trunc(billing.packageMinutes) * 60,
        );
        const overtimeSeconds = Math.max(0, elapsed - includedSeconds);

        if (overtimeSeconds === 0) {
            return normalizeAmount(packagePrice, precision, roundingMode);
        }
        if (billing.rateAmount === null) return null;

        const overtimeAmount = prorateCurrencyAmount(
            billing.rateAmount,
            overtimeSeconds,
            unitSeconds,
            precision,
            roundingMode,
        );
        if (overtimeAmount === null) return null;

        const overtimeAmountUnits = parseAmountUnits(overtimeAmount);
        if (overtimeAmountUnits === null) return null;

        return normalizeAmount(
            packagePrice + overtimeAmountUnits,
            precision,
            roundingMode,
        );
    }

    if (
        billing.rateAmount === null ||
        billing.billingUnitMinutes === null
    ) {
        return null;
    }

    return prorateCurrencyAmount(
        billing.rateAmount,
        elapsed,
        unitSeconds,
        precision,
        roundingMode,
    );
}
