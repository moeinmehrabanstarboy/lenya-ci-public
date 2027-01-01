import { Head, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import {
    ArrowLeftRight,
    Building2,
    Check,
    CircleUserRound,
    Layers3,
    Users,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { markOnboardingStepCompleted } from '@/lib/onboarding-progress';

type AvailableWorkspace = {
    id: number;
    tenantId: number;
    tenantName: string;
    type: string;
    name: string;
    role: string;
};

type WorkspaceDirectoryPageProps = {
    locale?: string;
    tenancy?: {
        isTenantOwner?: boolean;
        availableWorkspaces?: AvailableWorkspace[];
        currentWorkspaceId?: number | null;
        currentWorkspace?: {
            id: number;
            name: string;
            type: string;
        } | null;
    };
};

export default function WorkspaceDirectory() {
    const { props } = usePage<WorkspaceDirectoryPageProps>();
    const workspaces = props.tenancy?.availableWorkspaces ?? [];
    const currentWorkspaceId = props.tenancy?.currentWorkspaceId ?? null;
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const [switchingId, setSwitchingId] = useState<number | null>(null);

    useEffect(() => {
        if (workspaces.length > 0) {
            void markOnboardingStepCompleted('workspace');
        }
    }, [workspaces.length]);

    const switchWorkspace = (workspaceId: number): void => {
        if (
            switchingId !== null ||
            workspaceId === currentWorkspaceId ||
            !Number.isSafeInteger(workspaceId) ||
            workspaceId < 1
        ) {
            return;
        }

        setSwitchingId(workspaceId);
        router.post(
            '/workspace/switch',
            { workspace_id: workspaceId },
            {
                preserveScroll: true,
                onFinish: () => setSwitchingId(null),
            },
        );
    };

    return (
        <>
            <Head title={translate(locale, 'workspace.directory.pageTitle')} />

            <main className="space-y-6" dir={direction}>
                <PageContextHeader
                    title={
                        <>{translate(locale, 'workspace.directory.heading')}</>
                    }
                    description={
                        <>
                            {translate(
                                locale,
                                'workspace.directory.description',
                            )}
                        </>
                    }
                    dataTourTarget="workspace-overview"
                    actions={
                        <>
                            <div className="min-w-0">
                                <div className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
                                    <Layers3
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {translate(
                                        locale,
                                        'workspace.directory.brand',
                                    )}
                                </div>
                            </div>
                            <div
                                className="flex flex-wrap items-center gap-2"
                                data-lenya-tour-target="workspace-actions"
                            >
                                <div className="inline-flex min-h-10 items-center gap-2 self-start rounded-full bg-muted px-3 text-xs font-medium text-muted-foreground sm:self-auto">
                                    <span>
                                        {workspaces.length.toLocaleString(
                                            locale === 'fa' ? 'fa-IR' : locale,
                                        )}
                                    </span>
                                    <span>
                                        {translate(
                                            locale,
                                            'workspace.directory.available',
                                        )}
                                    </span>
                                </div>
                                {props.tenancy?.isTenantOwner && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="min-h-11"
                                        onClick={() =>
                                            router.visit('/tenant/members')
                                        }
                                    >
                                        <Users
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {translate(
                                            locale,
                                            'tenant.members.title',
                                        )}
                                    </Button>
                                )}
                            </div>
                        </>
                    }
                ></PageContextHeader>

                {workspaces.length > 0 ? (
                    <section
                        className="grid gap-3 md:grid-cols-2 xl:grid-cols-3"
                        aria-label={translate(
                            locale,
                            'workspace.directory.listLabel',
                        )}
                        data-lenya-tour-target="workspace-list"
                    >
                        {workspaces.map((workspace) => {
                            const active = workspace.id === currentWorkspaceId;
                            const switching = switchingId === workspace.id;
                            const roleKey = `workspace.card.role.${workspace.role}`;
                            const localizedRole = translate(locale, roleKey);
                            const roleLabel =
                                localizedRole === roleKey
                                    ? workspace.role
                                    : localizedRole;
                            const Icon =
                                workspace.type === 'personal'
                                    ? CircleUserRound
                                    : Building2;

                            return (
                                <article
                                    key={workspace.id}
                                    className="min-w-0 rounded-2xl border border-border bg-card p-4 shadow-sm transition-[border-color,box-shadow] hover:border-primary/40 hover:shadow-md sm:p-5"
                                >
                                    <div className="flex items-start gap-3">
                                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                            <Icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate text-sm font-semibold">
                                                {workspace.name}
                                            </h2>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {workspace.tenantName}
                                            </p>
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    workspace.type ===
                                                        'personal'
                                                        ? 'workspace.personal'
                                                        : 'workspace.business',
                                                )}
                                                {' · '}
                                                {roleLabel}
                                            </p>
                                        </div>
                                        {active && (
                                            <span
                                                className="inline-flex shrink-0 items-center gap-1 rounded-full bg-primary/10 px-2 py-1 text-[11px] font-semibold text-primary"
                                                aria-label={translate(
                                                    locale,
                                                    'workspace.directory.active',
                                                )}
                                            >
                                                <Check
                                                    className="size-3"
                                                    aria-hidden="true"
                                                />
                                                {translate(
                                                    locale,
                                                    'workspace.directory.active',
                                                )}
                                            </span>
                                        )}
                                    </div>

                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={active ? 'outline' : 'default'}
                                        className="mt-5 min-h-11 w-full"
                                        disabled={
                                            active || switchingId !== null
                                        }
                                        aria-pressed={active}
                                        onClick={() =>
                                            switchWorkspace(workspace.id)
                                        }
                                    >
                                        {switching ? (
                                            translate(
                                                locale,
                                                'workspace.directory.switching',
                                            )
                                        ) : active ? (
                                            translate(
                                                locale,
                                                'workspace.directory.current',
                                            )
                                        ) : (
                                            <>
                                                <ArrowLeftRight
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {translate(
                                                    locale,
                                                    'workspace.directory.switch',
                                                )}
                                            </>
                                        )}
                                    </Button>
                                </article>
                            );
                        })}
                    </section>
                ) : (
                    <section className="rounded-2xl border border-dashed border-border bg-card p-8 text-center">
                        <Layers3
                            className="mx-auto size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="mt-3 text-base font-semibold">
                            {translate(
                                locale,
                                'workspace.directory.emptyTitle',
                            )}
                        </h2>
                        <p className="mx-auto mt-2 max-w-lg text-sm leading-7 text-muted-foreground">
                            {translate(
                                locale,
                                'workspace.directory.emptyDescription',
                            )}
                        </p>
                        <Button
                            type="button"
                            className="mt-4 min-h-11"
                            variant="outline"
                            onClick={() => router.visit('/dashboard')}
                        >
                            {translate(
                                locale,
                                'workspace.directory.backToDashboard',
                            )}
                        </Button>
                    </section>
                )}
            </main>
        </>
    );
}

WorkspaceDirectory.layout = {
    breadcrumbs: [
        {
            title: 'فضاهای کاری',
            href: '/workspaces',
        },
    ],
};
