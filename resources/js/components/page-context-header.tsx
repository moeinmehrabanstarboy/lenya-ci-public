import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useId,
    useMemo,
    useState,
    isValidElement,
    type ReactNode,
} from 'react';

import { localeDirection } from '@/lib/locale';

export type PageContextHeaderConfig = {
    title: ReactNode;
    description?: ReactNode;
    backHref?: string;
    backLabel?: string;
    backAction?: ReactNode;
    eyebrow?: ReactNode;
    dataTourTarget?: string;
    actions?: ReactNode;
};

type RegisteredHeader = {
    owner: string;
    header: PageContextHeaderConfig;
};

type PageContextHeaderContextValue = {
    header: PageContextHeaderConfig | null;
    register: (owner: string, header: PageContextHeaderConfig | null) => void;
};

const PageContextHeaderContext =
    createContext<PageContextHeaderContextValue | null>(null);

function areValuesEquivalent(left: unknown, right: unknown): boolean {
    if (Object.is(left, right)) return true;

    if (typeof left === 'function' && typeof right === 'function') {
        return true;
    }

    if (Array.isArray(left) || Array.isArray(right)) {
        return (
            Array.isArray(left) &&
            Array.isArray(right) &&
            left.length === right.length &&
            left.every((value, index) =>
                areValuesEquivalent(value, right[index]),
            )
        );
    }

    if (isValidElement(left) && isValidElement(right)) {
        return (
            left.type === right.type &&
            left.key === right.key &&
            areValuesEquivalent(left.props, right.props)
        );
    }

    if (
        left !== null &&
        right !== null &&
        typeof left === 'object' &&
        typeof right === 'object'
    ) {
        const leftRecord = left as Record<string, unknown>;
        const rightRecord = right as Record<string, unknown>;
        const leftKeys = Object.keys(leftRecord);
        const rightKeys = Object.keys(rightRecord);

        return (
            leftKeys.length === rightKeys.length &&
            leftKeys.every(
                (key) =>
                    Object.prototype.hasOwnProperty.call(rightRecord, key) &&
                    areValuesEquivalent(leftRecord[key], rightRecord[key]),
            )
        );
    }

    return false;
}

export function PageContextHeaderProvider({
    children,
}: {
    children: ReactNode;
}) {
    const [registered, setRegistered] = useState<RegisteredHeader | null>(null);

    const register = useCallback(
        (owner: string, header: PageContextHeaderConfig | null) => {
            setRegistered((current) => {
                if (header === null) {
                    return current?.owner === owner ? null : current;
                }

                if (
                    current?.owner === owner &&
                    areValuesEquivalent(current.header.title, header.title) &&
                    areValuesEquivalent(
                        current.header.description,
                        header.description,
                    ) &&
                    areValuesEquivalent(
                        current.header.backHref,
                        header.backHref,
                    ) &&
                    areValuesEquivalent(
                        current.header.backLabel,
                        header.backLabel,
                    ) &&
                    areValuesEquivalent(
                        current.header.backAction,
                        header.backAction,
                    ) &&
                    areValuesEquivalent(
                        current.header.eyebrow,
                        header.eyebrow,
                    ) &&
                    areValuesEquivalent(
                        current.header.dataTourTarget,
                        header.dataTourTarget,
                    ) &&
                    areValuesEquivalent(current.header.actions, header.actions)
                ) {
                    return current;
                }

                return { owner, header };
            });
        },
        [],
    );

    const value = useMemo(
        () => ({ header: registered?.header ?? null, register }),
        [registered, register],
    );

    return (
        <PageContextHeaderContext.Provider value={value}>
            {children}
        </PageContextHeaderContext.Provider>
    );
}

export function usePageContextHeader(): PageContextHeaderConfig | null {
    return useContext(PageContextHeaderContext)?.header ?? null;
}

/**
 * Registers the current page's heading in the authenticated application's
 * shared navigation context. Outside that shell it remains visible inline.
 */
export function PageContextHeader({
    title,
    description,
    backHref,
    backLabel,
    backAction,
    eyebrow,
    dataTourTarget,
    actions,
    children,
}: PageContextHeaderConfig & { children?: ReactNode }) {
    const context = useContext(PageContextHeaderContext);
    const owner = useId();
    const register = context?.register;
    const locale = usePage<{ locale?: string }>().props.locale;
    const direction = localeDirection(locale);

    useEffect(() => {
        if (!register) return;

        return () => register(owner, null);
    }, [register, owner]);

    useEffect(() => {
        if (!register) return;

        register(owner, {
            title,
            description,
            backHref,
            backLabel,
            backAction,
            eyebrow,
            dataTourTarget,
            actions,
        });
    }, [
        register,
        owner,
        title,
        description,
        backHref,
        backLabel,
        backAction,
        eyebrow,
        dataTourTarget,
        actions,
    ]);

    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;

    return (
        <>
            {register ? null : (
                <header className="lenya-page-header-fallback space-y-3">
                    {backAction ? (
                        <div className="lenya-nav-page-back">{backAction}</div>
                    ) : backHref ? (
                        <Link
                            href={backHref}
                            className="inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                        >
                            <BackIcon className="size-4" aria-hidden="true" />
                            {backLabel ??
                                (direction === 'rtl' ? 'بازگشت' : 'Back')}
                        </Link>
                    ) : null}
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0 space-y-1">
                            {eyebrow ? (
                                <span className="text-xs font-semibold text-muted-foreground">
                                    {eyebrow}
                                </span>
                            ) : null}
                            <h1
                                data-lenya-tour-target={dataTourTarget}
                                className="text-2xl font-bold tracking-tight"
                            >
                                {title}
                            </h1>
                            {description ? (
                                <p className="text-sm leading-6 text-muted-foreground">
                                    {description}
                                </p>
                            ) : null}
                        </div>
                        {actions ? (
                            <div className="flex flex-wrap items-center gap-2">
                                {actions}
                            </div>
                        ) : null}
                    </div>
                </header>
            )}
            {children}
        </>
    );
}
