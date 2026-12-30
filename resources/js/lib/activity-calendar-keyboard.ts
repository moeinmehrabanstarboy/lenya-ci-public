export function getActivityCalendarKeyboardTarget(
    date: string,
    key: string,
    locale: string,
    from: string,
    to: string,
): string | null {
    const [year, month, day] = date.split('-').map(Number);
    if (
        !Number.isInteger(year) ||
        !Number.isInteger(month) ||
        !Number.isInteger(day)
    ) {
        return null;
    }

    const weekday = new Date(
        Date.UTC(year, month - 1, day, 12, 0, 0),
    ).getUTCDay();
    const firstWeekdayOffset =
        locale === 'fa' ? (weekday + 1) % 7 : (weekday + 6) % 7;

    let offset: number;
    switch (key) {
        case 'ArrowLeft':
            offset = -7;
            break;
        case 'ArrowRight':
            offset = 7;
            break;
        case 'ArrowUp':
            offset = -1;
            break;
        case 'ArrowDown':
            offset = 1;
            break;
        case 'Home':
            offset = -firstWeekdayOffset;
            break;
        case 'End':
            offset = 6 - firstWeekdayOffset;
            break;
        default:
            return null;
    }

    const target = new Date(Date.UTC(year, month - 1, day + offset, 12, 0, 0));
    const targetDate = [
        target.getUTCFullYear(),
        String(target.getUTCMonth() + 1).padStart(2, '0'),
        String(target.getUTCDate()).padStart(2, '0'),
    ].join('-');

    if (targetDate < from) return from;
    if (targetDate > to) return to;

    return targetDate;
}
