import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    ArrowRight,
    Building2,
    CircleUserRound,
    ClipboardList,
    Factory,
    FolderKanban,
    Gamepad2,
    Hotel,
    Settings,
    ShoppingBag,
    Store,
    Utensils,
    Wallet,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import WorkspaceBranchSetupDialog from '@/components/workspaces/core/WorkspaceBranchSetupDialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { WorkspaceSummary } from '@/types';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Props = { workspace: WorkspaceSummary };

export default function WorkspaceCard({ workspace }: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const DirectionArrow = direction === 'rtl' ? ArrowLeft : ArrowRight;
    const [restoring, setRestoring] = useState(false);
    const [branchGuideOpen, setBranchGuideOpen] = useState(false);
    const [restoreDialogOpen, setRestoreDialogOpen] = useState(false);

    function restoreWorkspace() {
        if (!workspace.canRestore || restoring) return;

        setRestoreDialogOpen(false);
        setRestoring(true);
        router.post(
            '/workspaces/' + workspace.id + '/restore',
            {},
            {
                preserveScroll: true,
                onFinish: () => setRestoring(false),
            },
        );
    }

    const isPersonal = workspace.type === 'personal';
    const roleLabel = (() => {
        switch (workspace.role) {
            case 'owner':
                return translate(locale, 'workspace.card.role.owner');
            case 'admin':
                return translate(locale, 'workspace.card.role.admin');
            case 'manager':
                return translate(locale, 'workspace.card.role.manager');
            case 'member':
                return translate(locale, 'workspace.card.role.member');
            default:
                return workspace.role;
        }
    })();
    const hasManagementLinks =
        workspace.canViewWorkspaceSettings ||
        workspace.canViewBranches ||
        workspace.canViewMembers;
    const businessType =
        workspace.organization?.business_type?.trim().toLowerCase() ?? '';
    const profileFamily = workspace.workspaceProfile?.family ?? 'commercial';
    const canReadAnyBusinessModule =
        workspace.canReadOperations ||
        workspace.canReadManufacturing ||
        workspace.canReadProjects ||
        workspace.canReadRestaurant ||
        workspace.canReadGaming ||
        workspace.canReadHospitality ||
        workspace.canReadStore;
    const canWriteAnyBusinessModule =
        workspace.canWriteOperations ||
        workspace.canWriteManufacturing ||
        workspace.canWriteProjects ||
        workspace.canWriteRestaurant ||
        workspace.canWriteGaming ||
        workspace.canWriteHospitality ||
        workspace.canWriteStore;
    const isViewOnly =
        workspace.isReadOnly ||
        (canReadAnyBusinessModule && !canWriteAnyBusinessModule);
    const businessDashboard = (() => {
        if (isPersonal || workspace.isArchived) return null;

        if (workspace.active_branches_count === 0) {
            return {
                href: '/workspaces/' + workspace.id + '/branches',
                label: workspace.canManageBranches
                    ? workspace.branches_count === 0
                        ? translate(locale, 'workspace.card.branch.first')
                        : translate(locale, 'workspace.card.branch.activate')
                    : translate(locale, 'workspace.card.branch.prepare'),
                requiresBranchSetup: true,
                icon: <Building2 aria-hidden="true" className="me-2 size-4" />,
            };
        }

        if (profileFamily === 'industrial') {
            return workspace.canReadManufacturing
                ? {
                      href: '/workspaces/' + workspace.id + '/manufacturing',
                      requiresBranchSetup: false,
                      label: translate(
                          locale,
                          'workspace.card.open.manufacturing',
                      ),
                      icon: (
                          <Factory aria-hidden="true" className="me-2 size-4" />
                      ),
                  }
                : null;
        }

        if (profileFamily === 'contracting') {
            return workspace.canReadProjects
                ? {
                      href: '/workspaces/' + workspace.id + '/projects',
                      requiresBranchSetup: false,
                      label: translate(locale, 'workspace.card.open.projects'),
                      icon: (
                          <FolderKanban
                              aria-hidden="true"
                              className="me-2 size-4"
                          />
                      ),
                  }
                : null;
        }

        if (['retail', 'store', 'shop', 'market'].includes(businessType)) {
            return workspace.canReadStore
                ? {
                      href: '/workspaces/' + workspace.id + '/store',
                      requiresBranchSetup: false,
                      label: translate(locale, 'workspace.card.open.store'),
                      icon: (
                          <ShoppingBag
                              aria-hidden="true"
                              className="me-2 size-4"
                          />
                      ),
                  }
                : null;
        }

        if (['restaurant', 'cafe'].includes(businessType)) {
            return workspace.canReadRestaurant
                ? {
                      href: '/workspaces/' + workspace.id + '/restaurant',
                      requiresBranchSetup: false,
                      label:
                          businessType === 'cafe'
                              ? translate(locale, 'workspace.card.open.cafe')
                              : translate(
                                    locale,
                                    'workspace.card.open.restaurant',
                                ),
                      icon: (
                          <Utensils
                              aria-hidden="true"
                              className="me-2 size-4"
                          />
                      ),
                  }
                : null;
        }

        if (
            [
                'gaming',
                'gaming_center',
                'game_net',
                'game-net',
                'گیم نت',
                'گیم‌نت',
            ].includes(businessType)
        ) {
            return workspace.canReadGaming
                ? {
                      href: '/workspaces/' + workspace.id + '/gaming',
                      requiresBranchSetup: false,
                      label: translate(locale, 'workspace.card.open.gaming'),
                      icon: (
                          <Gamepad2
                              aria-hidden="true"
                              className="me-2 size-4"
                          />
                      ),
                  }
                : null;
        }

        if (
            [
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
            ].includes(businessType)
        ) {
            const isGuestHouse = [
                'guest_house',
                'guesthouse',
                'اقامتگاه',
            ].includes(businessType);

            return workspace.canReadHospitality
                ? {
                      href: '/workspaces/' + workspace.id + '/hospitality',
                      requiresBranchSetup: false,
                      label: isGuestHouse
                          ? translate(locale, 'workspace.card.open.hospitality')
                          : translate(locale, 'workspace.card.open.hotel'),
                      icon: (
                          <Hotel aria-hidden="true" className="me-2 size-4" />
                      ),
                  }
                : null;
        }

        return null;
    })();
    return (
        <Card
            dir={direction}
            className="dashboard-workspace-item flex h-full flex-col"
        >
            <CardHeader className="gap-3 p-5">
                <div className="flex items-start justify-between gap-3">
                    <span className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        {isPersonal ? (
                            <CircleUserRound
                                aria-hidden="true"
                                className="size-5"
                            />
                        ) : profileFamily === 'industrial' ? (
                            <Factory aria-hidden="true" className="size-5" />
                        ) : profileFamily === 'contracting' ? (
                            <FolderKanban
                                aria-hidden="true"
                                className="size-5"
                            />
                        ) : (
                            <Store aria-hidden="true" className="size-5" />
                        )}
                    </span>
                    <div className="flex flex-wrap justify-end gap-2">
                        <span className="rounded-full bg-muted px-3 py-1 text-xs text-foreground">
                            {isPersonal
                                ? translate(
                                      locale,
                                      'workspace.card.badge.personal',
                                  )
                                : (workspace.workspaceProfile?.name ??
                                  translate(
                                      locale,
                                      'workspace.card.badge.business',
                                  ))}
                        </span>
                        {!isPersonal && workspace.isArchived && (
                            <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.card.badge.archived',
                                )}
                            </span>
                        )}
                        {!isPersonal && !workspace.isArchived && isViewOnly && (
                            <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.card.badge.readOnly',
                                )}
                            </span>
                        )}
                    </div>
                </div>
                <CardTitle className="mt-1 text-lg leading-8 break-words">
                    {workspace.name}
                </CardTitle>
                <CardDescription>
                    {isPersonal
                        ? translate(
                              locale,
                              'workspace.card.description.personal',
                          )
                        : (workspace.organization?.name ??
                          translate(
                              locale,
                              'workspace.card.description.business',
                          ))}
                </CardDescription>
                {!isPersonal && (
                    <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <span className="rounded-full border px-2.5 py-1">
                            {workspace.isCollaborative
                                ? translate(
                                      locale,
                                      'workspace.card.badge.collaborative',
                                  )
                                : translate(
                                      locale,
                                      'workspace.card.badge.owned',
                                  )}
                        </span>
                        {workspace.isCollaborative && (
                            <>
                                <span>
                                    {translate(
                                        locale,
                                        'workspace.card.role.label',
                                        { role: roleLabel },
                                    )}
                                </span>
                                {workspace.ownerName && (
                                    <span>
                                        {translate(
                                            locale,
                                            'workspace.card.owner.label',
                                            { owner: workspace.ownerName },
                                        )}
                                    </span>
                                )}
                            </>
                        )}
                    </div>
                )}
            </CardHeader>
            <CardContent className="mt-auto space-y-3 px-5 pb-5">
                {!isPersonal && workspace.isArchived && (
                    <div className="space-y-3 rounded-lg border border-dashed bg-muted/40 px-3 py-3">
                        <p
                            role="note"
                            className="text-xs leading-5 text-muted-foreground"
                        >
                            {translate(locale, 'workspace.card.archived.note')}
                        </p>
                        {workspace.canRestore ? (
                            <Button
                                className="w-full"
                                disabled={restoring}
                                onClick={() => setRestoreDialogOpen(true)}
                            >
                                {restoring
                                    ? translate(
                                          locale,
                                          'workspace.card.restoring',
                                      )
                                    : translate(
                                          locale,
                                          'workspace.card.restore',
                                      )}
                            </Button>
                        ) : (
                            <p className="text-xs leading-5 text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.card.restoreOwnerOnly',
                                )}
                            </p>
                        )}
                    </div>
                )}
                {!isPersonal && !workspace.isArchived && isViewOnly && (
                    <p
                        role="note"
                        className="rounded-lg border border-dashed bg-muted/40 px-3 py-2 text-xs leading-5 text-muted-foreground"
                    >
                        {workspace.isReadOnly
                            ? translate(
                                  locale,
                                  'workspace.card.readOnly.subscription',
                              )
                            : translate(
                                  locale,
                                  'workspace.card.readOnly.access',
                              )}
                    </p>
                )}
                <div className="flex items-center justify-between text-sm text-muted-foreground">
                    <span className="inline-flex items-center gap-2">
                        <Building2 aria-hidden="true" className="size-4" />
                        {isPersonal
                            ? translate(locale, 'workspace.card.personal')
                            : translate(locale, 'workspace.card.branches')}
                    </span>
                    {!isPersonal && (
                        <span className="font-medium text-foreground">
                            {workspace.branches_count.toLocaleString(
                                locale === 'fa' ? 'fa-IR' : locale,
                            )}
                        </span>
                    )}
                </div>
                {isPersonal ? (
                    workspace.canViewFinancialAccounts ? (
                        <Button asChild className="w-full">
                            <Link href="/personal-finance">
                                <Wallet
                                    aria-hidden="true"
                                    className="me-2 size-4"
                                />
                                {translate(
                                    locale,
                                    'workspace.card.open.personalFinance',
                                )}
                                <DirectionArrow
                                    aria-hidden="true"
                                    className="ms-auto size-4"
                                />
                            </Link>
                        </Button>
                    ) : (
                        <p
                            role="status"
                            className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground"
                        >
                            {translate(
                                locale,
                                'workspace.card.personalFinanceUnavailable',
                            )}
                        </p>
                    )
                ) : workspace.canViewFinancialAccounts ? (
                    <Button asChild variant="outline" className="w-full">
                        <Link
                            href={
                                '/workspaces/' +
                                workspace.id +
                                '/financial-accounts'
                            }
                        >
                            <Wallet
                                aria-hidden="true"
                                className="me-2 size-4"
                            />
                            {translate(
                                locale,
                                'workspace.card.open.financialAccounts',
                            )}
                            <DirectionArrow
                                aria-hidden="true"
                                className="ms-auto size-4"
                            />
                        </Link>
                    </Button>
                ) : null}
                {businessDashboard && (
                    <Button asChild className="w-full">
                        <Link
                            href={businessDashboard.href}
                            onClick={(event) => {
                                if (businessDashboard.requiresBranchSetup) {
                                    event.preventDefault();
                                    setBranchGuideOpen(true);
                                }
                            }}
                        >
                            {businessDashboard.icon}
                            {businessDashboard.label}
                            <DirectionArrow
                                aria-hidden="true"
                                className="ms-auto size-4"
                            />
                        </Link>
                    </Button>
                )}
                {!isPersonal && workspace.canReadOperations && (
                    <Button asChild variant="outline" className="w-full">
                        <Link
                            href={'/workspaces/' + workspace.id + '/operations'}
                            onClick={(event) => {
                                if (workspace.active_branches_count === 0) {
                                    event.preventDefault();
                                    setBranchGuideOpen(true);
                                }
                            }}
                        >
                            <ClipboardList
                                aria-hidden="true"
                                className="me-2 size-4"
                            />
                            {translate(
                                locale,
                                'workspace.card.open.operations',
                            )}
                            <DirectionArrow
                                aria-hidden="true"
                                className="ms-auto size-4"
                            />
                        </Link>
                    </Button>
                )}
                {!isPersonal &&
                    profileFamily !== 'industrial' &&
                    workspace.canReadManufacturing && (
                        <Button asChild variant="outline" className="w-full">
                            <Link
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/manufacturing'
                                }
                            >
                                <Factory
                                    aria-hidden="true"
                                    className="me-2 size-4"
                                />
                                {translate(
                                    locale,
                                    'workspace.card.open.manufacturingModule',
                                )}
                                <DirectionArrow
                                    aria-hidden="true"
                                    className="ms-auto size-4"
                                />
                            </Link>
                        </Button>
                    )}
                {!isPersonal &&
                    profileFamily !== 'contracting' &&
                    workspace.canReadProjects && (
                        <Button asChild variant="outline" className="w-full">
                            <Link
                                href={
                                    '/workspaces/' + workspace.id + '/projects'
                                }
                            >
                                <FolderKanban
                                    aria-hidden="true"
                                    className="me-2 size-4"
                                />
                                {translate(
                                    locale,
                                    'workspace.card.open.projectsModule',
                                )}
                                <DirectionArrow
                                    aria-hidden="true"
                                    className="ms-auto size-4"
                                />
                            </Link>
                        </Button>
                    )}
                {!isPersonal && workspace.canViewReports && (
                    <Button asChild variant="outline" className="w-full">
                        <Link
                            href={
                                '/workspaces/' +
                                workspace.id +
                                '/financial-reports'
                            }
                        >
                            <ClipboardList
                                aria-hidden="true"
                                className="me-2 size-4"
                            />
                            {translate(
                                locale,
                                'workspace.card.open.financialReports',
                            )}
                            <DirectionArrow
                                aria-hidden="true"
                                className="ms-auto size-4"
                            />
                        </Link>
                    </Button>
                )}
                {!isPersonal && hasManagementLinks && (
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        {workspace.canViewWorkspaceSettings && (
                            <Button
                                asChild
                                variant="outline"
                                className="w-full"
                            >
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/settings'
                                    }
                                >
                                    <Settings
                                        aria-hidden="true"
                                        className="me-2 size-4"
                                    />
                                    {translate(
                                        locale,
                                        'workspace.card.manage.workspaceSettings',
                                    )}
                                </Link>
                            </Button>
                        )}
                        {workspace.canViewWorkspaceSettings && (
                            <Button
                                asChild
                                variant="outline"
                                className="w-full"
                            >
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/organization'
                                    }
                                >
                                    {translate(
                                        locale,
                                        'workspace.card.manage.organizationSettings',
                                    )}
                                </Link>
                            </Button>
                        )}
                        {workspace.canViewBranches && (
                            <Button
                                asChild
                                variant="outline"
                                className="w-full"
                            >
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/branches'
                                    }
                                >
                                    {translate(
                                        locale,
                                        'workspace.card.manage.branches',
                                    )}
                                </Link>
                            </Button>
                        )}
                        {workspace.canViewMembers && (
                            <Button
                                asChild
                                variant="outline"
                                className="w-full sm:col-span-2"
                            >
                                <Link
                                    href={
                                        '/workspaces/' +
                                        workspace.id +
                                        '/members'
                                    }
                                >
                                    {translate(
                                        locale,
                                        'workspace.card.manage.members',
                                    )}
                                </Link>
                            </Button>
                        )}
                    </div>
                )}
            </CardContent>
            <WorkspaceBranchSetupDialog
                open={branchGuideOpen}
                onOpenChange={setBranchGuideOpen}
                workspace={workspace}
            />
            <Dialog
                open={restoreDialogOpen}
                onOpenChange={setRestoreDialogOpen}
            >
                <DialogContent dir={direction} className="sm:max-w-md">
                    <DialogHeader
                        className={
                            direction === 'rtl' ? 'text-right' : 'text-left'
                        }
                    >
                        <DialogTitle>
                            {translate(
                                locale,
                                'workspace.card.restoreDialog.title',
                            )}
                        </DialogTitle>
                        <DialogDescription className="leading-7">
                            {translate(
                                locale,
                                'workspace.card.restoreDialog.description',
                                { name: workspace.name },
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={restoring}
                            onClick={() => setRestoreDialogOpen(false)}
                        >
                            {translate(
                                locale,
                                'workspace.card.restoreDialog.cancel',
                            )}
                        </Button>
                        <Button
                            type="button"
                            disabled={restoring}
                            onClick={restoreWorkspace}
                        >
                            {restoring
                                ? translate(locale, 'workspace.card.restoring')
                                : translate(locale, 'workspace.card.restore')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Card>
    );
}
