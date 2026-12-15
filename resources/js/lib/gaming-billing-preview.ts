type RoundingMode = 'half_up' | 'half_even' | 'down' | 'up';

export type GamingBillingSnapshot = {
    rateAmount: string | null;
    billingUnitMinutes: number | null;
    minimumUnits: number | null;
    packageMinutes: number | null;
    packagePrice: string | null;
};

const SCALE = 10_000n;

function parseAmountUnits(value: string): bigint | null {
    const match = /^(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,4}))?$/.exec(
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

function multiplyCurrencyAmounts(
    left: string,
    right: string,
    precision: number,
    mode: RoundingMode,
): string | null {
    const leftUnits = parseAmountUnits(left);
    const rightUnits = parseAmountUnits(right);
    if (leftUnits === null || rightUnits === null) return null;
    const safePrecision = Math.max(0, Math.min(4, Math.trunc(precision)));
    const divisor = 10n ** BigInt(8 - safePrecision);
    const product = leftUnits * rightUnits;
    let quotient = product / divisor;
    if (shouldRoundUp(quotient, product % divisor, divisor, mode))
        quotient += 1n;
    return formatAmountUnits(quotient * 10n ** BigInt(4 - safePrecision));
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
        if (overtimeSeconds === 0)
            return normalizeAmount(packagePrice, precision, roundingMode);
        if (billing.rateAmount === null) return null;
        const overtimeUnits = Math.ceil(overtimeSeconds / unitSeconds);
        const overtimeAmount = multiplyCurrencyAmounts(
            billing.rateAmount,
            String(overtimeUnits),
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
        billing.billingUnitMinutes === null ||
        billing.minimumUnits === null
    ) {
        return null;
    }
    const billableUnits = Math.max(
        Math.max(0, Math.trunc(billing.minimumUnits)),
        Math.ceil(elapsed / unitSeconds),
    );
    return multiplyCurrencyAmounts(
        billing.rateAmount,
        String(billableUnits),
        precision,
        roundingMode,
    );
}
