import { useEffect, useState, type ReactNode } from 'react';
import { Clock3 } from 'lucide-react';

type LiveElapsedTimeProps = {
    initialSeconds: number;
    running: boolean;
    className?: string;
    render?: (elapsedSeconds: number) => ReactNode;
};

type ClockState = {
    seconds: number;
    capturedAt: number;
    now: number;
    initialSeconds: number;
    running: boolean;
};

const safeSeconds = (seconds: number) =>
    Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;

const formatElapsed = (seconds: number) => {
    const safe = safeSeconds(seconds);
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const remaining = safe % 60;

    return [hours, minutes, remaining]
        .map((part) => String(part).padStart(2, '0'))
        .join(':');
};

export default function LiveElapsedTime({
    initialSeconds,
    running,
    className,
    render,
}: LiveElapsedTimeProps) {
    const [clock, setClock] = useState<ClockState>(() => {
        const capturedAt = Date.now();
        const seconds = safeSeconds(initialSeconds);

        return {
            seconds,
            capturedAt,
            now: capturedAt,
            initialSeconds: seconds,
            running,
        };
    });

    useEffect(() => {
        setClock((previous) => {
            const now = Date.now();
            const previousElapsed =
                previous.seconds +
                (previous.running
                    ? Math.floor(Math.max(0, now - previous.capturedAt) / 1000)
                    : 0);
            const nextInitialSeconds = safeSeconds(initialSeconds);
            const hasNewServerSnapshot =
                nextInitialSeconds !== previous.initialSeconds ||
                running !== previous.running;

            return {
                seconds: hasNewServerSnapshot
                    ? nextInitialSeconds
                    : previousElapsed,
                capturedAt: now,
                now,
                initialSeconds: nextInitialSeconds,
                running,
            };
        });
    }, [initialSeconds, running]);

    useEffect(() => {
        if (!running) return;

        const interval = window.setInterval(() => {
            const now = Date.now();
            setClock((previous) => ({ ...previous, now }));
        }, 1000);

        return () => window.clearInterval(interval);
    }, [running, clock.capturedAt]);

    const elapsedSeconds =
        clock.seconds +
        (clock.running
            ? Math.floor(Math.max(0, clock.now - clock.capturedAt) / 1000)
            : 0);

    return (
        <span
            className={[
                'inline-flex items-center gap-1.5 tabular-nums',
                className,
            ]
                .filter(Boolean)
                .join(' ')}
            dir="ltr"
        >
            <Clock3
                className="size-3.5 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <span
                role="timer"
                aria-label={'مدت زمان سپری‌شده ' + formatElapsed(elapsedSeconds)}
                className="font-mono font-medium"
            >
                {render
                    ? render(elapsedSeconds)
                    : formatElapsed(elapsedSeconds)}
            </span>
            {running && (
                <span
                    aria-hidden="true"
                    className="size-1.5 animate-pulse rounded-full bg-emerald-500 motion-reduce:animate-none"
                />
            )}
        </span>
    );
}
