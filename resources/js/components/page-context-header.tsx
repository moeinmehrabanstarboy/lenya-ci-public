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

export function PageContextHeaderProvider({
    children,
}: {
    children: ReactNode;
}) {
    const [registered, setRegistered] = useState<RegisteredHeader | null>(
        null,
    );

    const register = useCallback(
        (owner: string, header: PageContextHeaderConfig | null) => {
            setRegistered((current) => {
                if (header === null) {
                    return current?.owner === owner ? null : current;
                }

                if (
                    current?.owner === owner &&
                    current.header.title === header.title &&
                    current.header.description === header.description &&
                    current.header.backHref === header.backHref &&
                    current.header.backLabel === header.backLabel &&
                    current.header.backAction === header.backAction &&
                    current.header.eyebrow === header.eyebrow &&
                    current.header.dataTourTarget === header.dataTourTarget &&
                    current.header.actions === header.actions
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
    }, [register, owner, title, description, backHref, backLabel, backAction, eyebrow, dataTourTarget, actions]);

    const BackIcon = direction === 'rtl' ? ArrowRight : ArrowLeft;

    return (
        <>
        {register ? null : <header className="lenya-page-header-fallback space-y-3">
            {backAction ? (
                <div className="lenya-nav-page-back">{backAction}</div>
            ) : backHref ? (
                <Link
                    href={backHref}
                    className="inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <BackIcon className="size-4" aria-hidden="true" />
                    {backLabel ?? (direction === 'rtl' ? 'بازگشت' : 'Back')}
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
        </header>}
        {children}
        </>
    );
}
