import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Clock3 } from 'lucide-react';

type LiveElapsedTimeProps = {
    initialSeconds: number;
    running: boolean;
    className?: string;
    render?: (elapsedSeconds: number) => ReactNode;
};

const formatElapsed = (seconds: number) => {
    const safe = Math.max(0, Math.floor(seconds));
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
    const baseline = useMemo(
        () => ({
            seconds: Math.max(0, Math.floor(initialSeconds)),
            capturedAt: Date.now(),
        }),
        [initialSeconds, running],
    );
    const [now, setNow] = useState(() => baseline.capturedAt);

    useEffect(() => {
        if (!running) return;

        const updateClock = () => setNow(Date.now());
        updateClock();
        const interval = window.setInterval(updateClock, 1000);

        return () => window.clearInterval(interval);
    }, [running, baseline.capturedAt]);

    const elapsedSeconds =
        baseline.seconds +
        (running
            ? Math.floor(Math.max(0, now - baseline.capturedAt) / 1000)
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
