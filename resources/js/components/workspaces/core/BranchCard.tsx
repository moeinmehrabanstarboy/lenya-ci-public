import {
    MapPin,
    Pencil,
    Phone,
    Trash2,
    Users,
    ArrowLeftRight,
} from 'lucide-react';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
    const [isRenaming, setIsRenaming] = useState(false);
    const [renameDraft, setRenameDraft] = useState(branch.name);
    const [renameProcessing, setRenameProcessing] = useState(false);
    const [renameFeedback, setRenameFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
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

    function cancelRename(): void {
        if (renameProcessing) return;

        setRenameDraft(branch.name);
        setRenameFeedback(null);
        setIsRenaming(false);
    }

    function saveRename(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (renameProcessing) return;

        const name = renameDraft.trim();

        if (name.length === 0) {
            setRenameFeedback({
                type: 'alert',
                message: translate(locale, 'branch.card.renameRequired'),
            });
            return;
        }

        if (name.length > 150) {
            setRenameFeedback({
                type: 'alert',
                message: translate(locale, 'branch.card.renameTooLong'),
            });
            return;
        }

        if (name === branch.name) {
            setIsRenaming(false);
            setRenameFeedback(null);
            return;
        }

        setRenameFeedback(null);
        setRenameProcessing(true);

        router.put(
            '/branches/' + branch.id,
            { name },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRenameDraft(name);
                    setIsRenaming(false);
                    setRenameFeedback({
                        type: 'status',
                        message: translate(locale, 'branch.card.renameSuccess'),
                    });
                },
                onError: (errors) => {
                    setRenameFeedback({
                        type: 'alert',
                        message:
                            errors.name ??
                            translate(locale, 'branch.card.renameFailed'),
                    });
                },
                onFinish: () => setRenameProcessing(false),
            },
        );
    }

    return (
        <article
            dir={direction}
            className="workspace-branch-card rounded-xl border bg-card p-4 sm:p-5"
        >
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        {isRenaming ? (
                            <form
                                onSubmit={saveRename}
                                aria-label={translate(
                                    locale,
                                    'branch.card.renameAria',
                                    { name: branch.name },
                                )}
                                className="flex min-w-0 flex-1 flex-wrap items-center gap-2"
                            >
                                <div className="min-w-[12rem] flex-1">
                                    <Input
                                        id={`branch-${branch.id}-rename`}
                                        type="text"
                                        autoFocus
                                        required
                                        maxLength={150}
                                        value={renameDraft}
                                        onChange={(event) => {
                                            setRenameDraft(event.target.value);
                                            setRenameFeedback(null);
                                        }}
                                        aria-label={translate(
                                            locale,
                                            'branch.card.renameLabel',
                                        )}
                                        aria-invalid={
                                            renameFeedback?.type === 'alert'
                                        }
                                        aria-describedby={[
                                            `branch-${branch.id}-rename-hint`,
                                            ...(renameFeedback?.type === 'alert'
                                                ? [
                                                      `branch-${branch.id}-rename-feedback`,
                                                  ]
                                                : []),
                                        ].join(' ')}
                                        dir={direction}
                                        className="h-10 min-w-0"
                                    />
                                    <p
                                        id={`branch-${branch.id}-rename-hint`}
                                        className="mt-1 text-xs leading-5 text-muted-foreground"
                                    >
                                        {translate(
                                            locale,
                                            'branch.card.renameHint',
                                        )}
                                    </p>
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    className="min-h-11"
                                    disabled={
                                        renameProcessing ||
                                        renameDraft.trim().length === 0 ||
                                        renameDraft.trim() === branch.name
                                    }
                                >
                                    {renameProcessing
                                        ? translate(
                                              locale,
                                              'branch.card.renameSaving',
                                          )
                                        : translate(
                                              locale,
                                              'branch.card.renameSave',
                                          )}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    className="min-h-11"
                                    variant="ghost"
                                    disabled={renameProcessing}
                                    onClick={cancelRename}
                                >
                                    {translate(
                                        locale,
                                        'branch.card.renameCancel',
                                    )}
                                </Button>
                                {renameFeedback && (
                                    <p
                                        id={`branch-${branch.id}-rename-feedback`}
                                        role={
                                            renameFeedback.type === 'alert'
                                                ? 'alert'
                                                : 'status'
                                        }
                                        aria-live={
                                            renameFeedback.type === 'alert'
                                                ? 'assertive'
                                                : 'polite'
                                        }
                                        aria-atomic="true"
                                        className={
                                            renameFeedback.type === 'alert'
                                                ? 'w-full text-xs text-destructive'
                                                : 'w-full text-xs text-muted-foreground'
                                        }
                                    >
                                        {renameFeedback.message}
                                    </p>
                                )}
                            </form>
                        ) : (
                            <>
                                <h3 className="font-semibold break-words">
                                    {branch.name}
                                </h3>
                                {canManageBranches && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        className="h-11 min-w-11 px-2"
                                        aria-label={translate(
                                            locale,
                                            'branch.card.renameAria',
                                            { name: branch.name },
                                        )}
                                        title={translate(
                                            locale,
                                            'branch.card.rename',
                                        )}
                                        onClick={() => {
                                            setRenameDraft(branch.name);
                                            setRenameFeedback(null);
                                            setIsRenaming(true);
                                        }}
                                    >
                                        <Pencil
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        <span className="sr-only">
                                            {translate(
                                                locale,
                                                'branch.card.rename',
                                            )}
                                        </span>
                                    </Button>
                                )}
                                {renameFeedback?.type === 'status' && (
                                    <p
                                        role="status"
                                        aria-live="polite"
                                        aria-atomic="true"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {renameFeedback.message}
                                    </p>
                                )}
                            </>
                        )}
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
                                    className="min-h-11"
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
                                    className="min-h-11"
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
                                    className="min-h-11"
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
                                    className="min-h-11"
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
                                    className="min-h-11"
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
                                    className="min-h-11"
                                variant="outline"
                                onClick={() => onEdit(branch)}
                                disabled={isRenaming}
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
                                    className="min-h-11"
                                variant="destructive"
                                onClick={() => onDelete(branch)}
                                disabled={isRenaming}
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
