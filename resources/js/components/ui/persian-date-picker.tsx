import * as React from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Clock3,
} from 'lucide-react';

import { cn } from '@/lib/utils';
import { normalizeLocale } from '@/lib/locale';
import {
    daysInPersianMonth,
    formatPersianDateInput,
    formatPersianTimeInput,
    getTehranTodayGregorianDate,
    getTehranTodayPersianParts,
    gregorianToPersianParts,
    normalizeTimeInput,
    parsePersianDateInput,
    persianToGregorianDate,
    toLatinDigits,
    toPersianDigits,
} from '@/lib/persian-calendar';

type PersianInputType = 'date' | 'datetime-local' | 'time';

type PersianDateInputProps = Omit<
    React.ComponentProps<'input'>,
    'type' | 'value' | 'defaultValue'
> & {
    type: PersianInputType;
    value?: string | number | readonly string[];
    defaultValue?: string | number | readonly string[];
    calendarPresentation?: 'popover' | 'modal';
};

const monthNames = [
    'فروردین',
    'اردیبهشت',
    'خرداد',
    'تیر',
    'مرداد',
    'شهریور',
    'مهر',
    'آبان',
    'آذر',
    'دی',
    'بهمن',
    'اسفند',
];

const weekDays = [
    'شنبه',
    'یکشنبه',
    'دوشنبه',
    'سه‌شنبه',
    'چهارشنبه',
    'پنجشنبه',
    'جمعه',
];

const dateInputBaseClass =
    'h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 py-1 text-sm tabular-nums shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50';

function inputEvent(value: string): React.ChangeEvent<HTMLInputElement> {
    return {
        target: { value },
        currentTarget: { value },
    } as unknown as React.ChangeEvent<HTMLInputElement>;
}

function asString(value: PersianDateInputProps['value']): string {
    if (Array.isArray(value)) return value.join(',');
    return value == null ? '' : String(value);
}

function datePart(value: string): string {
    return /^\d{4}-\d{2}-\d{2}/.test(value)
        ? value.slice(0, 10)
        : '';
}

function timePart(value: string): string {
    const match = value.match(/[T ](\d{2}:\d{2})/);
    return match?.[1] ?? '';
}

function shiftPersianMonth(
    year: number,
    month: number,
    amount: number,
): { year: number; month: number } {
    let nextYear = year;
    let nextMonth = month + amount;

    while (nextMonth < 1) {
        nextMonth += 12;
        nextYear -= 1;
    }

    while (nextMonth > 12) {
        nextMonth -= 12;
        nextYear += 1;
    }

    return { year: nextYear, month: nextMonth };
}

function DateCalendar({
    value,
    min,
    max,
    onSelect,
    onClose,
    presentation,
}: {
    value: string;
    min?: string;
    max?: string;
    onSelect: (date: string) => void;
    onClose: () => void;
    presentation: 'popover' | 'modal';
}) {
    const selectedParts = gregorianToPersianParts(value);
    const todayGregorian = getTehranTodayGregorianDate();
    const todayParts = getTehranTodayPersianParts();
    const initialParts = selectedParts ?? todayParts ?? { year: 1404, month: 1, day: 1 };
    const [visible, setVisible] = useState(initialParts);
    const [modalVisible, setModalVisible] = useState(false);
    const dialogRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (presentation !== 'modal') return;

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        const frame = window.requestAnimationFrame(() => {
            setModalVisible(true);
            dialogRef.current?.focus();
        });

        return () => {
            document.body.style.overflow = previousOverflow;
            window.cancelAnimationFrame(frame);
        };
    }, [presentation]);

    useEffect(() => {
        if (selectedParts) setVisible(selectedParts);
    }, [value]);

    const firstGregorian = persianToGregorianDate(
        visible.year,
        visible.month,
        1,
    );
    const monthLength = daysInPersianMonth(visible.year, visible.month);

    const cells = useMemo(() => {
        if (!firstGregorian || monthLength < 1) return [];

        const firstDay = new Date(firstGregorian + 'T00:00:00Z');
        const offset = (firstDay.getUTCDay() + 1) % 7;

        return Array.from({ length: offset + monthLength }, (_, index) => {
            const day = index - offset + 1;
            return day > 0 ? day : null;
        });
    }, [firstGregorian, monthLength]);

    const isInRange = (date: string) =>
        (!min || date >= min.slice(0, 10)) &&
        (!max || date <= max.slice(0, 10));

    function choose(day: number) {
        const date = persianToGregorianDate(
            visible.year,
            visible.month,
            day,
        );
        if (date && isInRange(date)) {
            onSelect(date);
            requestClose();
        }
    }

    function requestClose() {
        if (presentation === 'modal') {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                onClose();
                return;
            }

            setModalVisible(false);
            return;
        }
        onClose();
    }

    function handleModalKeyDown(event: React.KeyboardEvent<HTMLDivElement>) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            requestClose();
            return;
        }

        if (event.key !== 'Tab') return;

        const focusable = dialogRef.current?.querySelectorAll<HTMLElement>(
            'button:not(:disabled), [href], input:not(:disabled), [tabindex]:not([tabindex="-1"])',
        );

        if (!focusable?.length) {
            event.preventDefault();
            dialogRef.current?.focus();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (
            event.shiftKey &&
            (document.activeElement === first ||
                document.activeElement === dialogRef.current)
        ) {
            event.preventDefault();
            last.focus();
        } else if (
            !event.shiftKey &&
            (document.activeElement === last ||
                document.activeElement === dialogRef.current)
        ) {
            event.preventDefault();
            first.focus();
        }
    }

    function moveMonth(amount: number) {
        setVisible((current) => ({
            ...shiftPersianMonth(current.year, current.month, amount),
            day: 1,
        }));
    }

    const calendar = (
        <div
            ref={presentation === 'modal' ? dialogRef : undefined}
            role="dialog"
            aria-modal={presentation === 'modal' ? true : undefined}
            tabIndex={presentation === 'modal' ? -1 : undefined}
            onKeyDown={
                presentation === 'modal' ? handleModalKeyDown : undefined
            }
            data-slot="persian-date-calendar"
            aria-label="انتخاب تاریخ شمسی"
            className={
                presentation === 'modal'
                    ? cn(
                          'persian-date-calendar--glass relative w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-[2rem] border border-border bg-popover text-popover-foreground shadow-2xl transition-[opacity,transform] duration-200 ease-out motion-reduce:transition-none',
                          modalVisible
                              ? 'translate-y-0 scale-100 opacity-100'
                              : 'translate-y-3 scale-[0.97] opacity-0',
                      )
                    : 'absolute right-0 top-[calc(100%+0.5rem)] z-[70] w-[min(21rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-border bg-popover text-popover-foreground shadow-2xl'
            }
        >
            <div className="persian-date-calendar-header p-3">
                {presentation === 'modal' ? (
                    <p className="mb-2 text-right text-xs font-semibold text-muted-foreground">
                        انتخاب تاریخ
                    </p>
                ) : null}
                <div className="persian-date-calendar-nav flex items-center justify-between gap-2">
                    <button
                        type="button"
                        onClick={() => moveMonth(-1)}
                        aria-label="ماه قبل"
                        className="persian-date-calendar-month-nav flex min-h-11 min-w-11 items-center justify-center rounded-xl p-2 transition-colors hover:bg-background/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <ChevronRight className="size-4" />
                    </button>
                    <div className="persian-date-calendar-month text-center">
                        <p className="font-bold">
                            {monthNames[visible.month - 1]}
                        </p>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {toPersianDigits(visible.year)}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => moveMonth(1)}
                        aria-label="ماه بعد"
                        className="persian-date-calendar-month-nav flex min-h-11 min-w-11 items-center justify-center rounded-xl p-2 transition-colors hover:bg-background/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <ChevronLeft className="size-4" />
                    </button>
                </div>
            </div>

            <div className="persian-date-calendar-grid grid grid-cols-7 gap-1 px-3 pt-3">
                {weekDays.map((day) => (
                    <div
                        key={day}
                        className="py-1 text-center text-[0.68rem] font-semibold text-muted-foreground"
                    >
                        {day}
                    </div>
                ))}
                {cells.map((day, index) => {
                    if (day === null) {
                        return <span key={'empty-' + index} />;
                    }

                    const gregorian = persianToGregorianDate(
                        visible.year,
                        visible.month,
                        day,
                    );
                    const selected =
                        selectedParts?.year === visible.year &&
                        selectedParts.month === visible.month &&
                        selectedParts.day === day;
                    const today =
                        todayParts?.year === visible.year &&
                        todayParts.month === visible.month &&
                        todayParts.day === day;
                    const disabled = !gregorian || !isInRange(gregorian);

                    return (
                        <button
                            key={day}
                            type="button"
                            disabled={disabled}
                            aria-label={
                                toPersianDigits(
                                    visible.year +
                                        '/' +
                                        visible.month +
                                        '/' +
                                        day,
                                )
                            }
                            aria-pressed={selected}
                            aria-current={today ? 'date' : undefined}
                            onClick={() => choose(day)}
                            className={cn(
                                'persian-date-calendar-day flex min-h-11 aspect-square items-center justify-center rounded-lg text-sm tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                selected
                                    ? 'bg-primary font-bold text-primary-foreground shadow-sm'
                                    : today
                                      ? 'border border-primary/50 bg-primary/5 font-semibold text-primary'
                                      : 'hover:bg-accent',
                                disabled && 'cursor-not-allowed opacity-30',
                            )}
                        >
                            {toPersianDigits(day)}
                        </button>
                    );
                })}
            </div>

            <div className="persian-date-calendar-footer flex items-center justify-between gap-2 border-t border-border/70 p-3">
                <button
                    type="button"
                    disabled={!isInRange(todayGregorian)}
                    onClick={() => {
                        onSelect(todayGregorian);
                        requestClose();
                    }}
                    className="min-h-11 rounded-lg px-4 py-2 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    امروز
                </button>
                <button
                    type="button"
                    onClick={requestClose}
                    className="min-h-11 rounded-lg px-4 py-2 text-xs text-muted-foreground transition-colors hover:bg-muted"
                >
                    بستن
                </button>
            </div>
        </div>
    );

    if (presentation !== 'modal' || typeof document === 'undefined') {
        return calendar;
    }

    return createPortal(
        <div
            data-slot="persian-date-calendar-overlay"
            className={cn(
                'fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/45 p-4 backdrop-blur-[10px] transition-opacity duration-200 ease-out motion-reduce:transition-none',
                modalVisible ? 'opacity-100' : 'opacity-0',
            )}
            onClick={(event) => {
                if (event.target === event.currentTarget) requestClose();
            }}
            onTransitionEnd={(event) => {
                if (
                    event.target === event.currentTarget &&
                    event.propertyName === 'opacity' &&
                    !modalVisible
                ) {
                    onClose();
                }
            }}
        >
            {calendar}
        </div>,
        document.body,
    );
}

function PersianTimeField({
    value,
    onValueChange,
    min,
    max,
    className,
    disabled,
    readOnly,
    required,
    id,
    placeholder = 'ساعت و دقیقه',
    onBlur,
    onFocus,
    onKeyDown,
    autoComplete,
    'aria-label': ariaLabel,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
}: {
    value: string;
    onValueChange: (value: string) => void;
    min?: string;
    max?: string;
    className?: string;
    disabled?: boolean;
    readOnly?: boolean;
    required?: boolean;
    id?: string;
    placeholder?: string;
    onBlur?: React.FocusEventHandler<HTMLInputElement>;
    onFocus?: React.FocusEventHandler<HTMLInputElement>;
    onKeyDown?: React.KeyboardEventHandler<HTMLInputElement>;
    autoComplete?: string;
    'aria-label'?: string;
    'aria-invalid'?: React.AriaAttributes['aria-invalid'];
    'aria-describedby'?: string;
}) {
    const [draft, setDraft] = useState(formatPersianTimeInput(value));

    useEffect(() => {
        setDraft(formatPersianTimeInput(value));
    }, [value]);

    function handleChange(next: string) {
        setDraft(toPersianDigits(toLatinDigits(next)));
        const normalized = normalizeTimeInput(next);
        if (
            normalized !== null &&
            (!min || normalized >= min.slice(0, 5)) &&
            (!max || normalized <= max.slice(0, 5))
        ) {
            onValueChange(normalized);
        }
    }

    function normalizeDraft() {
        const normalized = normalizeTimeInput(draft);
        const withinRange =
            normalized !== null &&
            (!min || normalized >= min.slice(0, 5)) &&
            (!max || normalized <= max.slice(0, 5));
        setDraft(
            withinRange
                ? formatPersianTimeInput(normalized)
                : formatPersianTimeInput(value),
        );
    }

    return (
        <div className="relative min-w-0">
            <Clock3 className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <input
                id={id}
                type="text"
                inputMode="numeric"
                dir="ltr"
                data-slot="input"
                maxLength={5}
                autoComplete={autoComplete ?? 'off'}
                placeholder={placeholder}
                value={draft}
                disabled={disabled}
                readOnly={readOnly}
                required={required}
                aria-label={ariaLabel}
                aria-invalid={ariaInvalid}
                aria-describedby={ariaDescribedBy}
                onChange={(event) => handleChange(event.target.value)}
                onBlur={(event) => {
                    normalizeDraft();
                    onBlur?.(event);
                }}
                onFocus={onFocus}
                onKeyDown={onKeyDown}
                className={cn(
                    dateInputBaseClass,
                    'pr-9 text-center tracking-wider',
                    className,
                )}
            />
        </div>
    );
}

function PersianDateField({
    value,
    onValueChange,
    min,
    max,
    className,
    disabled,
    readOnly,
    required,
    id,
    placeholder = 'سال / ماه / روز',
    onBlur,
    onFocus,
    onKeyDown,
    autoComplete,
    'aria-label': ariaLabel,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
    calendarPresentation = 'modal',
}: {
    value: string;
    onValueChange: (value: string) => void;
    min?: string;
    max?: string;
    calendarPresentation?: 'popover' | 'modal';
    className?: string;
    disabled?: boolean;
    readOnly?: boolean;
    required?: boolean;
    id?: string;
    placeholder?: string;
    onBlur?: React.FocusEventHandler<HTMLInputElement>;
    onFocus?: React.FocusEventHandler<HTMLInputElement>;
    onKeyDown?: React.KeyboardEventHandler<HTMLInputElement>;
    autoComplete?: string;
    'aria-label'?: string;
    'aria-invalid'?: React.AriaAttributes['aria-invalid'];
    'aria-describedby'?: string;
}) {
    const containerRef = useRef<HTMLDivElement>(null);
    const calendarTriggerRef = useRef<HTMLButtonElement>(null);
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState(formatPersianDateInput(value));
    const selectedParts = gregorianToPersianParts(value);

    useEffect(() => {
        setDraft(formatPersianDateInput(value));
    }, [value]);

    useEffect(() => {
        if (disabled || readOnly) setOpen(false);
    }, [disabled, readOnly]);

    useEffect(() => {
        if (
            !open ||
            disabled ||
            readOnly ||
            calendarPresentation === 'modal'
        ) return;

        const closeOnOutsideClick = (event: PointerEvent) => {
            if (
                event.target instanceof Node &&
                !containerRef.current?.contains(event.target)
            ) {
                setOpen(false);
            }
        };
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setOpen(false);
        };

        document.addEventListener('pointerdown', closeOnOutsideClick);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeOnOutsideClick);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [open, disabled, readOnly, calendarPresentation]);

    function isInRange(next: string) {
        return (!min || next >= min.slice(0, 10)) &&
            (!max || next <= max.slice(0, 10));
    }

    function commit(next: string) {
        if (next && !isInRange(next)) return;
        onValueChange(next);
        setDraft(formatPersianDateInput(next));
    }

    function handleTextChange(next: string) {
        const normalized = toPersianDigits(toLatinDigits(next));
        setDraft(normalized);

        if (!normalized.trim()) {
            commit('');
            return;
        }

        const parsed = parsePersianDateInput(normalized);
        if (parsed) commit(parsed);
    }

    function normalizeDraft() {
        const parsed = parsePersianDateInput(draft);
        if (parsed && isInRange(parsed)) {
            setDraft(formatPersianDateInput(parsed));
            commit(parsed);
        } else {
            setDraft(formatPersianDateInput(value));
        }
    }

    function closeCalendar() {
        setOpen(false);
        if (calendarPresentation === 'modal') {
            window.requestAnimationFrame(() => calendarTriggerRef.current?.focus());
        }
    }

    return (
        <div ref={containerRef} className="relative min-w-0 w-full">
            <input
                id={id}
                type="text"
                inputMode="numeric"
                dir="ltr"
                data-slot="input"
                maxLength={10}
                autoComplete={autoComplete ?? 'off'}
                placeholder={placeholder}
                value={draft}
                disabled={disabled}
                readOnly={readOnly}
                required={required}
                aria-label={ariaLabel}
                aria-invalid={ariaInvalid}
                aria-describedby={ariaDescribedBy}
                onClick={() => {
                    if (!disabled && !readOnly) setOpen(true);
                }}
                onChange={(event) => handleTextChange(event.target.value)}
                onBlur={(event) => {
                    normalizeDraft();
                    onBlur?.(event);
                }}
                onFocus={onFocus}
                onKeyDown={(event) => {
                    if (
                        event.key === 'Escape' &&
                        calendarPresentation !== 'modal'
                    ) {
                        setOpen(false);
                    }
                    onKeyDown?.(event);
                }}
                className={cn(
                    dateInputBaseClass,
                    'pr-10 text-center tracking-wider',
                    className,
                )}
            />
            <button
                ref={calendarTriggerRef}
                type="button"
                disabled={disabled || readOnly}
                tabIndex={disabled || readOnly ? -1 : 0}
                aria-label="باز کردن تقویم خورشیدی"
                aria-haspopup={readOnly || disabled ? undefined : 'dialog'}
                aria-expanded={open && !disabled && !readOnly}
                onClick={() => setOpen((current) => !current)}
                className="absolute right-1 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-40"
            >
                <CalendarDays className="size-4" />
            </button>
            {open && !disabled && !readOnly && (
                <DateCalendar
                    value={value}
                    min={min}
                    max={max}
                    presentation={calendarPresentation}
                    onSelect={(next) => {
                        commit(next);
                        if (calendarPresentation !== 'modal') setOpen(false);
                    }}
                    onClose={closeCalendar}
                />
            )}
            {selectedParts ? (
                <span className="sr-only">
                    تاریخ انتخاب‌شده: {monthNames[selectedParts.month - 1]}{' '}
                    {toPersianDigits(selectedParts.day)}{' '}
                    {toPersianDigits(selectedParts.year)}
                </span>
            ) : null}
        </div>
    );
}

export function PersianDateInput(props: PersianDateInputProps) {
    const {
        type,
        name,
        value,
        defaultValue,
        calendarPresentation = 'modal',
        onChange,
        min,
        max,
        className,
        disabled,
        readOnly,
        required,
        id,
        placeholder,
        onBlur,
        onFocus,
        onKeyDown,
        autoComplete,
        ...rest
    } = props;

    const controlled = value !== undefined;
    const [uncontrolledValue, setUncontrolledValue] = useState(
        asString(defaultValue),
    );

    useEffect(() => {
        if (!controlled) setUncontrolledValue(asString(defaultValue));
    }, [controlled, defaultValue]);

    const currentValue = controlled
        ? asString(value)
        : uncontrolledValue;
    const minValue = min == null ? undefined : String(min);
    const maxValue = max == null ? undefined : String(max);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);

    function updateValue(next: string) {
        if (!controlled) setUncontrolledValue(next);
        onChange?.(inputEvent(next));
    }

    const date = datePart(currentValue);
    const selectedTime = timePart(currentValue);
    const [pendingTime, setPendingTime] = useState(selectedTime);

    useEffect(() => {
        setPendingTime(selectedTime);
    }, [selectedTime]);

    // Persian users keep the custom Solar Hijri picker. Other locales use
    // the browser's locale-aware Gregorian date/time controls while the
    // application continues storing ISO 8601 values.
    if (locale !== 'fa') {
        const nativeValue =
            type === 'date'
                ? date
                : type === 'time'
                  ? normalizeTimeInput(currentValue) ?? ''
                  : date
                  ? `${date}T${selectedTime || '00:00'}`
                  : '';
        const nativeMin =
            type === 'date'
                ? datePart(minValue ?? '') || undefined
                : type === 'time'
                  ? normalizeTimeInput(minValue ?? '') ?? undefined
                  : minValue;
        const nativeMax =
            type === 'date'
                ? datePart(maxValue ?? '') || undefined
                : type === 'time'
                  ? normalizeTimeInput(maxValue ?? '') ?? undefined
                  : maxValue;

        return (
            <>
                {name ? (
                    <input
                        type="hidden"
                        name={name}
                        value={nativeValue}
                        disabled={disabled}
                    />
                ) : null}
                <input
                    {...rest}
                    id={id}
                    type={type}
                    lang={locale}
                    dir="ltr"
                    data-slot="input"
                    value={nativeValue}
                    min={nativeMin}
                    max={nativeMax}
                    placeholder={placeholder}
                    autoComplete={autoComplete ?? 'off'}
                    disabled={disabled}
                    readOnly={readOnly}
                    required={required}
                    onChange={(event) => updateValue(event.target.value)}
                    onBlur={onBlur}
                    onFocus={onFocus}
                    onKeyDown={onKeyDown}
                    className={cn(dateInputBaseClass, className)}
                />
            </>
        );
    }

    if (type === 'date') {
        return (
            <>
                {name ? (
                    <input
                        type="hidden"
                        name={name}
                        value={currentValue}
                        disabled={disabled}
                    />
                ) : null}
                <PersianDateField
                    value={currentValue}
                    onValueChange={updateValue}
                    min={minValue}
                    max={maxValue}
                    calendarPresentation={calendarPresentation}
                    className={className}
                    disabled={disabled}
                    readOnly={readOnly}
                    required={required}
                    id={id}
                    placeholder={placeholder ?? 'سال / ماه / روز'}
                    onBlur={onBlur}
                    onFocus={onFocus}
                    onKeyDown={onKeyDown}
                    autoComplete={autoComplete}
                    aria-label={rest['aria-label']}
                    aria-invalid={rest['aria-invalid']}
                    aria-describedby={rest['aria-describedby']}
                />
            </>
        );
    }

    if (type === 'time') {
        return (
            <>
                {name ? (
                    <input
                        type="hidden"
                        name={name}
                        value={normalizeTimeInput(currentValue) ?? ''}
                        disabled={disabled}
                    />
                ) : null}
                <PersianTimeField
                    value={currentValue}
                    onValueChange={updateValue}
                    min={minValue}
                    max={maxValue}
                    className={className}
                    disabled={disabled}
                    readOnly={readOnly}
                    required={required}
                    id={id}
                    placeholder={placeholder ?? 'ساعت و دقیقه'}
                    onBlur={onBlur}
                    onFocus={onFocus}
                    onKeyDown={onKeyDown}
                    autoComplete={autoComplete}
                    aria-label={rest['aria-label']}
                    aria-invalid={rest['aria-invalid']}
                    aria-describedby={rest['aria-describedby']}
                />
            </>
        );
    }

    const dateMin = minValue ? datePart(minValue) || minValue : undefined;
    const dateMax = maxValue ? datePart(maxValue) || maxValue : undefined;

    function updateDate(nextDate: string) {
        if (!nextDate) {
            updateValue('');
            return;
        }
        const nextTime = pendingTime || '00:00';
        setPendingTime(nextTime);
        updateValue(nextDate + 'T' + nextTime);
    }

    function updateTime(nextTime: string) {
        setPendingTime(nextTime);
        if (date) updateValue(date + 'T' + nextTime);
    }

    const minTime = minValue && datePart(minValue) === date ? timePart(minValue) : undefined;
    const maxTime = maxValue && datePart(maxValue) === date ? timePart(maxValue) : undefined;

    return (
        <div className="flex min-w-0 w-full items-center gap-2">
            {name ? (
                <input
                    type="hidden"
                    name={name}
                    value={date ? date + 'T' + (selectedTime || '00:00') : ''}
                    disabled={disabled}
                />
            ) : null}
            <div className="min-w-0 flex-1">
                <PersianDateField
                    value={date}
                    onValueChange={updateDate}
                    min={dateMin}
                    max={dateMax}
                    calendarPresentation={calendarPresentation}
                    className={className}
                    disabled={disabled}
                    readOnly={readOnly}
                    required={required}
                    id={id}
                    placeholder={placeholder ?? 'سال / ماه / روز'}
                    onBlur={onBlur}
                    onFocus={onFocus}
                    onKeyDown={onKeyDown}
                    autoComplete={autoComplete}
                    aria-label={rest['aria-label']}
                    aria-invalid={rest['aria-invalid']}
                    aria-describedby={rest['aria-describedby']}
                />
            </div>
            <div className="w-[7.5rem] shrink-0">
                <PersianTimeField
                    value={pendingTime}
                    onValueChange={updateTime}
                    min={minTime}
                    max={maxTime}
                    disabled={disabled}
                    readOnly={readOnly}
                    required={required}
                    placeholder="ساعت"
                    aria-label="ساعت"
                    className="pr-3"
                />
            </div>
            {minTime || maxTime ? (
                <span className="sr-only">
                    محدودیت ساعت از {minTime ?? 'ابتدا'} تا{' '}
                    {maxTime ?? 'انتها'}
                </span>
            ) : null}
        </div>
    );
}
