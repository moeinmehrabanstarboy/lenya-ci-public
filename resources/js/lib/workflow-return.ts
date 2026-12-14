const ACTIVE_CONTEXT_KEY = 'lenya:workflow-return:active';
const PENDING_CONTEXT_PREFIX = 'lenya:workflow-return:pending:';
const WINDOW_NAME_PREFIX = 'lenya-workflow-';
const CHANNEL_PREFIX = 'lenya:workflow-return:';
const CONTEXT_MAX_AGE_MS = 24 * 60 * 60 * 1000;

type WorkflowReturnMessage = {
    type: 'return' | 'dismiss';
    channelId: string;
};

export type WorkflowReturnContext = {
    channelId: string;
    returnTo: string;
    destinationLabel: string;
    createdAt: number;
};

type PendingDestination = {
    tab: Window;
    channel: BroadcastChannel;
    onVisibilityChange: () => void;
};

const pendingDestinations = new Map<string, PendingDestination>();

function safeInternalPath(value: unknown): string | null {
    if (
        typeof value !== 'string' ||
        !value.startsWith('/') ||
        value.startsWith('//') ||
        value.includes('\\')
    ) {
        return null;
    }

    try {
        const url = new URL(value, window.location.origin);
        return url.origin === window.location.origin
            ? url.pathname + url.search + url.hash
            : null;
    } catch {
        return null;
    }
}

function parseContext(raw: string | null): WorkflowReturnContext | null {
    if (!raw) return null;

    try {
        const value = JSON.parse(raw) as Partial<WorkflowReturnContext>;
        const returnTo = safeInternalPath(value.returnTo);
        const channelId =
            typeof value.channelId === 'string' &&
            /^[A-Za-z0-9-]{8,100}$/.test(value.channelId)
                ? value.channelId
                : null;
        const destinationLabel =
            typeof value.destinationLabel === 'string'
                ? value.destinationLabel.trim().slice(0, 120)
                : '';
        const createdAt =
            typeof value.createdAt === 'number' ? value.createdAt : 0;

        if (
            !returnTo ||
            !channelId ||
            !destinationLabel ||
            !createdAt ||
            Date.now() - createdAt > CONTEXT_MAX_AGE_MS ||
            createdAt > Date.now() + 60_000
        )
            return null;

        return { channelId, returnTo, destinationLabel, createdAt };
    } catch {
        return null;
    }
}

function finishPendingDestination(channelId: string): void {
    try {
        window.sessionStorage.removeItem(PENDING_CONTEXT_PREFIX + channelId);
    } catch {
        // Storage may be unavailable in hardened browser contexts.
    }

    const pending = pendingDestinations.get(channelId);
    if (!pending) return;

    document.removeEventListener(
        'visibilitychange',
        pending.onVisibilityChange,
    );
    pending.channel.close();
    pendingDestinations.delete(channelId);
}

export function openWorkflowDestination(
    destinationHref: string,
    destinationLabel: string,
): boolean {
    if (
        typeof window === 'undefined' ||
        typeof BroadcastChannel === 'undefined'
    )
        return false;

    let destinationUrl: URL;
    try {
        if (
            !destinationHref.startsWith('/') ||
            destinationHref.startsWith('//') ||
            destinationHref.includes('\\')
        )
            return false;

        destinationUrl = new URL(destinationHref, window.location.origin);
        if (destinationUrl.origin !== window.location.origin) return false;
    } catch {
        return false;
    }

    const channelId =
        window.crypto?.randomUUID?.() ??
        Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    const context: WorkflowReturnContext = {
        channelId,
        returnTo:
            window.location.pathname +
            window.location.search +
            window.location.hash,
        destinationLabel:
            destinationLabel.trim().slice(0, 120) || 'مورد موردنیاز',
        createdAt: Date.now(),
    };
    const pendingKey = PENDING_CONTEXT_PREFIX + channelId;

    let channel: BroadcastChannel;
    try {
        window.sessionStorage.setItem(pendingKey, JSON.stringify(context));
        channel = new BroadcastChannel(CHANNEL_PREFIX + channelId);
    } catch {
        try {
            window.sessionStorage.removeItem(pendingKey);
        } catch {
            // Ignore storage cleanup failures.
        }
        return false;
    }

    let targetWindow: Window | null = null;
    const onVisibilityChange = () => {
        if (document.visibilityState === 'visible' && targetWindow?.closed) {
            finishPendingDestination(channelId);
        }
    };

    channel.onmessage = (event: MessageEvent<WorkflowReturnMessage>) => {
        if (event.data?.channelId !== channelId) return;

        if (event.data.type === 'return') {
            finishPendingDestination(channelId);
            if (targetWindow && !targetWindow.closed) targetWindow.close();
            window.focus();
        } else if (event.data.type === 'dismiss') {
            finishPendingDestination(channelId);
        }
    };

    targetWindow = window.open(
        destinationUrl.href,
        WINDOW_NAME_PREFIX + channelId,
    );

    if (!targetWindow) {
        channel.close();
        window.sessionStorage.removeItem(pendingKey);
        return false;
    }

    // The destination uses sessionStorage + BroadcastChannel, not window.opener.
    try {
        targetWindow.opener = null;
    } catch {
        targetWindow.close();
        channel.close();
        window.sessionStorage.removeItem(pendingKey);
        return false;
    }

    pendingDestinations.set(channelId, {
        tab: targetWindow,
        channel,
        onVisibilityChange,
    });
    document.addEventListener('visibilitychange', onVisibilityChange);
    return true;
}

export function readWorkflowReturnContext(): WorkflowReturnContext | null {
    if (typeof window === 'undefined') return null;

    try {
        if (window.name.startsWith(WINDOW_NAME_PREFIX)) {
            const channelId = window.name.slice(WINDOW_NAME_PREFIX.length);
            const pendingKey = PENDING_CONTEXT_PREFIX + channelId;
            const pending = parseContext(
                window.sessionStorage.getItem(pendingKey),
            );
            window.name = '';

            if (pending && pending.channelId === channelId) {
                window.sessionStorage.setItem(
                    ACTIVE_CONTEXT_KEY,
                    JSON.stringify(pending),
                );
            }

            // Each newly opened tab keeps only the context addressed to it.
            for (
                let index = window.sessionStorage.length - 1;
                index >= 0;
                index -= 1
            ) {
                const key = window.sessionStorage.key(index);
                if (key?.startsWith(PENDING_CONTEXT_PREFIX)) {
                    window.sessionStorage.removeItem(key);
                }
            }
        }

        const context = parseContext(
            window.sessionStorage.getItem(ACTIVE_CONTEXT_KEY),
        );
        if (!context) {
            window.sessionStorage.removeItem(ACTIVE_CONTEXT_KEY);
            return null;
        }

        const currentPath =
            window.location.pathname +
            window.location.search +
            window.location.hash;
        if (currentPath === context.returnTo) {
            window.sessionStorage.removeItem(ACTIVE_CONTEXT_KEY);
            return null;
        }

        return context;
    } catch {
        return null;
    }
}

export function requestWorkflowReturn(context: WorkflowReturnContext): void {
    const returnTo = safeInternalPath(context.returnTo);
    if (!returnTo) return;

    try {
        const channel = new BroadcastChannel(
            CHANNEL_PREFIX + context.channelId,
        );
        channel.postMessage({
            type: 'return',
            channelId: context.channelId,
        } satisfies WorkflowReturnMessage);
        channel.close();

        // Fallback when the original tab was refreshed or closed.
        window.setTimeout(() => {
            if (!window.closed) window.location.assign(returnTo);
        }, 900);
    } catch {
        window.location.assign(returnTo);
    }
}

export function dismissWorkflowReturn(context: WorkflowReturnContext): void {
    try {
        window.sessionStorage.removeItem(ACTIVE_CONTEXT_KEY);
        const channel = new BroadcastChannel(
            CHANNEL_PREFIX + context.channelId,
        );
        channel.postMessage({
            type: 'dismiss',
            channelId: context.channelId,
        } satisfies WorkflowReturnMessage);
        channel.close();
    } catch {
        // The current tab is still dismissed when cross-tab messaging is unavailable.
    }
}
