import { Skeleton } from '@/components/ui/skeleton';

export type PageLoadingVariant = 'overview' | 'table' | 'form' | 'detail' | 'feed';

export function getPageLoadingVariant(path: string): PageLoadingVariant {
    const pathname = path.split(/[?#]/, 1)[0].toLocaleLowerCase();
    if (pathname === '/' || /\/(dashboard|reports|analytics|overview)(\/|$)/.test(pathname)) return 'overview';
    if (/\/(create|edit|new|settings|profile|security|appearance|setup|configure)(\/|$)/.test(pathname)) return 'form';
    if (/\/(announcements|missions|notifications|activity|inbox|feed)(\/|$)/.test(pathname)) return 'feed';
    if (/\/(show|detail|members?|branches?|workspaces?|invoices?|customers?|projects?)\/[^/]+(\/|$)/.test(pathname)) return 'detail';
    return 'table';
}

function LoadingHeader() {
    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0 flex-1 space-y-3">
                <Skeleton className="h-7 w-44 max-w-[70%] rounded-lg" />
                <Skeleton className="h-3 w-72 max-w-full rounded-full" />
            </div>
            <div className="flex gap-2">
                <Skeleton className="h-10 w-24 rounded-xl" />
                <Skeleton className="h-10 w-32 rounded-xl" />
            </div>
        </div>
    );
}

function OverviewSkeleton() {
    return (
        <>
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                {Array.from({ length: 4 }, (_, index) => <Skeleton key={index} variant="card" className="h-28 min-h-0 rounded-2xl" />)}
            </div>
            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(16rem,1fr)]">
                <Skeleton className="h-72 rounded-2xl" />
                <Skeleton className="h-72 rounded-2xl" />
            </div>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Skeleton className="h-52 rounded-2xl" />
                <Skeleton className="h-52 rounded-2xl" />
            </div>
        </>
    );
}

function TableSkeleton() {
    return (
        <>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Skeleton className="h-20 rounded-2xl" />
                <Skeleton className="h-20 rounded-2xl" />
                <Skeleton className="h-20 rounded-2xl" />
            </div>
            <div className="space-y-4 rounded-2xl border p-4 sm:p-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Skeleton className="h-10 w-full max-w-xs rounded-xl" />
                    <div className="flex gap-2">
                        <Skeleton className="h-10 w-24 rounded-xl" />
                        <Skeleton className="h-10 w-24 rounded-xl" />
                    </div>
                </div>
                <div className="space-y-3 pt-2">
                    {Array.from({ length: 7 }, (_, index) => (
                        <div key={index} className="grid grid-cols-3 items-center gap-3 border-b pb-3 last:border-0 sm:grid-cols-5">
                            <Skeleton className="h-4 w-full max-w-32 rounded-full" />
                            <Skeleton className="hidden h-4 w-full max-w-40 rounded-full sm:block" />
                            <Skeleton className="h-4 w-full max-w-24 rounded-full" />
                            <Skeleton className="hidden h-8 w-20 rounded-lg sm:block" />
                            <Skeleton className="h-4 w-12 justify-self-end rounded-full" />
                        </div>
                    ))}
                </div>
            </div>
        </>
    );
}

function FormSkeleton() {
    return (
        <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(16rem,0.8fr)]">
            <div className="space-y-5 rounded-2xl border p-4 sm:p-6">
                {Array.from({ length: 5 }, (_, index) => (
                    <div key={index} className="space-y-2">
                        <Skeleton className="h-4 w-28 rounded-full" />
                        <Skeleton className="h-11 w-full rounded-xl" />
                    </div>
                ))}
                <div className="flex justify-end gap-2 pt-2">
                    <Skeleton className="h-10 w-24 rounded-xl" />
                    <Skeleton className="h-10 w-32 rounded-xl" />
                </div>
            </div>
            <div className="space-y-4 rounded-2xl border p-4 sm:p-5">
                <Skeleton className="h-5 w-36 rounded-full" />
                <Skeleton className="h-28 w-full rounded-xl" />
                <Skeleton className="h-4 w-4/5 rounded-full" />
                <Skeleton className="h-4 w-3/5 rounded-full" />
            </div>
        </div>
    );
}

function DetailSkeleton() {
    return (
        <>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Skeleton className="h-24 rounded-2xl sm:col-span-2" />
                <Skeleton className="h-24 rounded-2xl" />
            </div>
            <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
                <Skeleton className="h-64 rounded-2xl" />
                <Skeleton className="h-64 rounded-2xl" />
            </div>
            <Skeleton className="h-44 rounded-2xl" />
        </>
    );
}

function FeedSkeleton() {
    return (
        <div className="space-y-3 rounded-2xl border p-4 sm:p-5">
            {Array.from({ length: 5 }, (_, index) => (
                <div key={index} className="flex items-start gap-3 border-b pb-4 last:border-0 last:pb-0">
                    <Skeleton variant="avatar" className="size-10 shrink-0" />
                    <div className="min-w-0 flex-1 space-y-2 pt-1">
                        <Skeleton className="h-4 w-2/5 rounded-full" />
                        <Skeleton className="h-3 w-4/5 max-w-xl rounded-full" />
                        <Skeleton className="h-3 w-1/3 rounded-full" />
                    </div>
                </div>
            ))}
        </div>
    );
}

export function PageLoadingSkeleton({ variant }: { variant: PageLoadingVariant }) {
    return (
        <div className="lenya-page-skeleton" data-slot="page-loading-skeleton" data-variant={variant} aria-hidden="true">
            <LoadingHeader />
            {variant === 'overview' ? <OverviewSkeleton /> : null}
            {variant === 'table' ? <TableSkeleton /> : null}
            {variant === 'form' ? <FormSkeleton /> : null}
            {variant === 'detail' ? <DetailSkeleton /> : null}
            {variant === 'feed' ? <FeedSkeleton /> : null}
        </div>
    );
}
