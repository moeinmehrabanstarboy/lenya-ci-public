import { Head, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type TenantMember = {
    id: number;
    name: string;
    email: string;
    role: string;
    status: 'active' | 'inactive';
    isDisabled: boolean;
    activeWorkspaceCount: number;
    inactiveWorkspaceCount: number;
    canChangeStatus: boolean;
};

type TenantMembersPageProps = {
    locale?: string;
    members: TenantMember[];
    currentUserId: number;
};

export default function TenantMembersPage() {
    const { props } = usePage<TenantMembersPageProps>();
    const locale = normalizeLocale(props.locale);
    const direction = localeDirection(locale);
    const members = props.members ?? [];
    const [updatingId, setUpdatingId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );

    const changeStatus = (member: TenantMember): void => {
        if (
            updatingId !== null ||
            !member.canChangeStatus ||
            (member.isDisabled && member.status === 'inactive')
        ) {
            return;
        }

        const status = member.status === 'active' ? 'inactive' : 'active';
        setFeedback(null);
        setUpdatingId(member.id);
        router.patch(
            `/tenant/members/${member.id}/status`,
            { status },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setFeedback({
                        type: 'status',
                        message: translate(
                            locale,
                            'tenant.members.statusUpdated',
                        ),
                    }),
                onError: () =>
                    setFeedback({
                        type: 'alert',
                        message: translate(
                            locale,
                            'tenant.members.statusUpdateFailed',
                        ),
                    }),
                onFinish: () => setUpdatingId(null),
            },
        );
    };

    return (
        <>
            <Head title={translate(locale, 'tenant.members.title')} />

            <main className="space-y-6" dir={direction}>
                <PageContextHeader
                                    title={<>{translate(locale, 'tenant.members.title')}</>}
                                    description={<>{translate(locale, 'tenant.members.description')}</>}
                                >
                                    <div className="space-y-3">
                <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <Users className="size-4" aria-hidden="true" />
                                        {translate(locale, 'tenant.members.title')}
                                    </div>
                                    </div>
                                </PageContextHeader>

                {feedback ? (
                    <p
                        role={feedback.type === 'alert' ? 'alert' : 'status'}
                        aria-live={
                            feedback.type === 'alert' ? 'assertive' : 'polite'
                        }
                        aria-atomic="true"
                        className={
                            feedback.type === 'alert'
                                ? 'rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive'
                                : 'rounded-xl border border-border bg-muted/40 px-4 py-3 text-sm text-foreground'
                        }
                    >
                        {feedback.message}
                    </p>
                ) : null}

                {members.length === 0 ? (
                    <section
                        data-lenya-tour-target="workspace-members"
                        className="rounded-2xl border border-dashed p-8 text-center"
                    >
                        <Users
                            className="mx-auto size-8 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p className="mt-3 text-sm text-muted-foreground">
                            {translate(locale, 'tenant.members.empty')}
                        </p>
                    </section>
                ) : (
                    <section
                        data-lenya-tour-target="workspace-members"
                        className="grid gap-3 lg:grid-cols-2"
                        aria-label={translate(locale, 'tenant.members.title')}
                    >
                        {members.map((member) => {
                            const isUpdating = updatingId === member.id;
                            const canRestore =
                                member.status === 'inactive' &&
                                !member.isDisabled;
                            const actionLabel =
                                member.status === 'active'
                                    ? 'tenant.members.suspend'
                                    : 'tenant.members.restore';

                            return (
                                <article
                                    key={member.id}
                                    className="min-w-0 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5"
                                >
                                    <div className="flex items-start gap-3">
                                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-muted text-muted-foreground">
                                            <ShieldCheck
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate text-sm font-semibold">
                                                {member.name}
                                            </h2>
                                            <p className="mt-1 text-xs break-all text-muted-foreground">
                                                {member.email}
                                            </p>
                                            <div className="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        member.role === 'owner'
                                                            ? 'tenant.members.owner'
                                                            : 'tenant.members.member',
                                                    )}
                                                </span>
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-muted-foreground">
                                                    {translate(
                                                        locale,
                                                        member.status ===
                                                            'active'
                                                            ? 'tenant.members.active'
                                                            : 'tenant.members.inactive',
                                                    )}
                                                </span>
                                                {member.isDisabled && (
                                                    <span className="rounded-full bg-muted px-2.5 py-1 text-muted-foreground">
                                                        {translate(
                                                            locale,
                                                            'tenant.members.disabledAccount',
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-3 text-xs leading-6 text-muted-foreground">
                                                {translate(
                                                    locale,
                                                    'tenant.members.workspaceSummary',
                                                    {
                                                        active: numberFormatter.format(
                                                            member.activeWorkspaceCount,
                                                        ),
                                                        inactive:
                                                            numberFormatter.format(
                                                                member.inactiveWorkspaceCount,
                                                            ),
                                                    },
                                                )}
                                            </p>
                                        </div>
                                    </div>

                                    {member.canChangeStatus && (
                                        <div className="mt-4 flex justify-end">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11"
                                                disabled={
                                                    updatingId !== null ||
                                                    (member.status ===
                                                        'inactive' &&
                                                        !canRestore)
                                                }
                                                aria-label={`${translate(locale, actionLabel)}: ${member.name}`}
                                                onClick={() =>
                                                    changeStatus(member)
                                                }
                                            >
                                                {isUpdating
                                                    ? translate(
                                                          locale,
                                                          'tenant.members.updating',
                                                      )
                                                    : translate(
                                                          locale,
                                                          actionLabel,
                                                      )}
                                            </Button>
                                        </div>
                                    )}
                                </article>
                            );
                        })}
                    </section>
                )}
            </main>
        </>
    );
}
