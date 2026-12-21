import {
    MapPin,
    Pencil,
    Phone,
    Trash2,
    Users,
    ArrowLeftRight,
} from 'lucide-react';
import { Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

export type CoreBranch = {
    id: number;
    name: string;
    code: string;
    phone: string | null;
    email: string | null;
    country_code: string;
    province: string | null;
    city: string | null;
    address: string | null;
    postal_code: string | null;
    is_main: boolean;
    status: string;
    can_view_staff: boolean;
    can_view_transfers: boolean;
    can_view_operations: boolean;
};

type BranchNavigationProps = {
    locale?: string;
    tenancy?: {
        workspaces?: Array<{
            id: number;
            organization: { business_type: string | null } | null;
        }>;
    };
};

type Props = {
    branch: CoreBranch;
    canManageBranches?: boolean;
    onEdit: (branch: CoreBranch) => void;
    onDelete: (branch: CoreBranch) => void;
};

export default function BranchCard({
    branch,
    canManageBranches = true,
    onEdit,
    onDelete,
}: Props) {
    const page = usePage();
    const pageProps = page.props as unknown as BranchNavigationProps;
    const locale = normalizeLocale(pageProps.locale);
    const direction = localeDirection(locale);
    const workspaceId = Number(
        page.url.match(/^\/workspaces\/(\d+)\/branches(?:\/|\?|$)/)?.[1] ?? 0,
    );
    const businessType =
        pageProps.tenancy?.workspaces?.find(
            (workspace) => workspace.id === workspaceId,
        )?.organization?.business_type ?? null;
    const restaurantEnabled = ['restaurant', 'cafe'].includes(
        businessType ?? '',
    );
    const gamingEnabled = [
        'gaming',
        'gaming_center',
        'game_net',
        'game-net',
        'گیم نت',
        'گیم‌نت',
    ].includes(businessType ?? '');
    const hospitalityEnabled = [
        'hotel',
        'hospitality',
        'accommodation',
        'lodging',
        'guest_house',
        'guesthouse',
        'resort',
        'hotel_guesthouse',
        'هتل',
        'اقامتگاه',
        'هتل و اقامتگاه',
    ].includes(businessType ?? '');
    const operationsBase =
        workspaceId > 0
            ? '/workspaces/' + workspaceId + '/branches/' + branch.id
            : '';
    const address = [branch.city, branch.province, branch.address]
        .filter(Boolean)
        .join(locale === 'fa' ? '، ' : ', ');
    return (
        <article
            dir={direction}
            className="workspace-branch-card rounded-xl border bg-card p-4 sm:p-5"
        >
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold break-words">
                            {branch.name}
                        </h3>
                        {branch.is_main && (
                            <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                {translate(locale, 'branch.card.main')}
                            </span>
                        )}
                        <span className="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                branch.status === 'active'
                                    ? 'branch.card.status.active'
                                    : 'branch.card.status.inactive',
                            )}
                        </span>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {translate(locale, 'branch.card.code', {
                            code: branch.code,
                        })}
                    </p>
                    {address && (
                        <p className="flex items-start gap-2 text-sm text-muted-foreground">
                            <MapPin
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0"
                            />
                            <span>{address}</span>
                        </p>
                    )}
                    {(branch.phone || branch.email) && (
                        <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            {branch.phone && (
                                <span className="inline-flex items-center gap-1.5">
                                    <Phone
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {branch.phone}
                                </span>
                            )}
                            {branch.email && (
                                <span dir="ltr">{branch.email}</span>
                            )}
                        </p>
                    )}
                    {branch.postal_code && (
                        <p className="text-xs text-muted-foreground">
                            {translate(locale, 'branch.card.postalCode', {
                                code: branch.postal_code,
                            })}
                        </p>
                    )}
                </div>
                <div className="flex shrink-0 flex-wrap gap-2">
                    {branch.can_view_staff && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            asChild
                        >
                            <Link
                                href={'/branches/' + branch.id + '/members'}
                                aria-label={translate(
                                    locale,
                                    'branch.card.staffAria',
                                    { name: branch.name },
                                )}
                            >
                                <Users
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(locale, 'branch.card.staff')}
                            </Link>
                        </Button>
                    )}
                    {branch.can_view_transfers && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            asChild
                        >
                            <Link
                                href={'/branches/' + branch.id + '/transfers'}
                                aria-label={translate(
                                    locale,
                                    'branch.card.transfersAria',
                                    { name: branch.name },
                                )}
                            >
                                <ArrowLeftRight
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(locale, 'branch.card.transfers')}
                            </Link>
                        </Button>
                    )}
                    {branch.status === 'active' &&
                        branch.can_view_operations &&
                        restaurantEnabled && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                asChild
                            >
                                <Link href={operationsBase + '/restaurant'}>
                                    {translate(
                                        locale,
                                        'branch.card.operations.restaurant',
                                    )}
                                </Link>
                            </Button>
                        )}
                    {branch.status === 'active' &&
                        branch.can_view_operations &&
                        gamingEnabled && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                asChild
                            >
                                <Link href={operationsBase + '/gaming'}>
                                    {translate(
                                        locale,
                                        'branch.card.operations.gaming',
                                    )}
                                </Link>
                            </Button>
                        )}
                    {branch.status === 'active' &&
                        branch.can_view_operations &&
                        hospitalityEnabled && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                asChild
                            >
                                <Link href={operationsBase + '/hospitality'}>
                                    {translate(
                                        locale,
                                        'branch.card.operations.hospitality',
                                    )}
                                </Link>
                            </Button>
                        )}
                    {canManageBranches && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => onEdit(branch)}
                                aria-label={translate(
                                    locale,
                                    'branch.card.editAria',
                                    { name: branch.name },
                                )}
                            >
                                <Pencil
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(locale, 'branch.card.edit')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="destructive"
                                onClick={() => onDelete(branch)}
                                aria-label={translate(
                                    locale,
                                    'branch.card.deleteAria',
                                    { name: branch.name },
                                )}
                                title={
                                    branch.is_main
                                        ? translate(
                                              locale,
                                              'branch.card.deleteMainTitle',
                                          )
                                        : undefined
                                }
                            >
                                <Trash2
                                    aria-hidden="true"
                                    className="me-1 size-4"
                                />
                                {translate(locale, 'branch.card.delete')}
                            </Button>
                        </>
                    )}
                </div>
            </div>
        </article>
    );
}
