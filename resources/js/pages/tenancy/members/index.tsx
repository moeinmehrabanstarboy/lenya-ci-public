import { Head, router, usePage } from '@inertiajs/react';
import { ShieldCheck, ShieldOff, Users } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type TenantMember = {
    id: number;
    name: string;
    email: string;
    role: string;
    status: 'active' | 'inactive';
    accountDisabled: boolean;
    activeWorkspaceCount: number;
    inactiveWorkspaceCount: number;
    isCurrentUser: boolean;
    isOwner: boolean;
    canSuspend: boolean;
    canReactivate: boolean;
};

type PageProps = {
    tenant: { id: number; name: string };
    members: TenantMember[];
    locale?: string;
};

export default function TenantMembersIndex() {
    const { tenant, members, locale: localePreference } =
        usePage<PageProps>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const [processingId, setProcessingId] = useState<number | null>(null);

    function updateStatus(member: TenantMember, status: 'active' | 'inactive') {
        if (processingId !== null || (status === 'active' && !member.canReactivate)) {
            return;
        }

        setProcessingId(member.id);
        router.patch(
            '/tenant/members/' + member.id + '/status',
            { status },
            {
                preserveScroll: true,
                onFinish: () => setProcessingId(null),
            },
        );
    }

    return (
        <>
            <Head title={translate(locale, 'tenant.members.title')} />

            <div className="space-y-6" dir={direction}>
                <Heading
                    variant="small"
                    title={translate(locale, 'tenant.members.title')}
                    description={translate(locale, 'tenant.members.description')}
                />

                <section
                    className="flex gap-3 rounded-xl border border-border bg-muted/30 p-4"
                    aria-label={translate(locale, 'tenant.members.notice')}
                >
                    <ShieldCheck
                        className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p className="text-sm leading-6 text-muted-foreground">
                        {translate(locale, 'tenant.members.notice')}
                    </p>
                </section>

                <section className="space-y-3" aria-label={tenant.name}>
                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Users className="size-4" aria-hidden="true" />
                        <span>{tenant.name}</span>
                        <span aria-hidden="true">·</span>
                        <span>{members.length.toLocaleString(locale)}</span>
                    </div>

                    {members.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                            {translate(locale, 'tenant.members.title')}
                        </div>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border">
                            {members.map((member) => {
                                const isProcessing = processingId === member.id;
                                const statusLabel = translate(
                                    locale,
                                    member.status === 'active'
                                        ? 'tenant.members.active'
                                        : 'tenant.members.inactive',
                                );

                                return (
                                    <article
                                        key={member.id}
                                        className="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between"
                                        aria-busy={isProcessing}
                                    >
                                        <div className="min-w-0 space-y-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="truncate font-medium">
                                                    {member.name}
                                                </p>
                                                {member.isOwner && (
                                                    <span className="rounded-full border border-border px-2 py-0.5 text-xs text-muted-foreground">
                                                        {translate(locale, 'tenant.members.owner')}
                                                    </span>
                                                )}
                                                <span
                                                    className={
                                                        member.status === 'active'
                                                            ? 'rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs text-emerald-700 dark:text-emerald-300'
                                                            : 'rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground'
                                                    }
                                                >
                                                    {statusLabel}
                                                </span>
                                                {member.accountDisabled && (
                                                    <span className="rounded-full bg-amber-500/10 px-2 py-0.5 text-xs text-amber-800 dark:text-amber-300">
                                                        {translate(locale, 'tenant.members.accountDisabled')}
                                                    </span>
                                                )}
                                            </div>

                                            <p className="break-all text-sm text-muted-foreground">
                                                {member.email}
                                            </p>

                                            <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                                <span>
                                                    {member.activeWorkspaceCount.toLocaleString(locale)}{' '}
                                                    {translate(locale, 'tenant.members.activeWorkspaces')}
                                                </span>
                                                <span>
                                                    {member.inactiveWorkspaceCount.toLocaleString(locale)}{' '}
                                                    {translate(locale, 'tenant.members.inactiveWorkspaces')}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 flex-wrap items-center gap-2">
                                            {member.isOwner ? (
                                                <span className="text-xs text-muted-foreground">
                                                    {translate(locale, 'tenant.members.protectedOwner')}
                                                </span>
                                            ) : member.canSuspend ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={isProcessing || processingId !== null}
                                                    onClick={() => updateStatus(member, 'inactive')}
                                                >
                                                    <ShieldOff className="me-1 size-4" />
                                                    {translate(locale, 'tenant.members.suspend')}
                                                </Button>
                                            ) : member.status === 'inactive' && member.canReactivate ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={isProcessing || processingId !== null}
                                                    onClick={() => updateStatus(member, 'active')}
                                                >
                                                    <ShieldCheck className="me-1 size-4" />
                                                    {translate(locale, 'tenant.members.reactivate')}
                                                </Button>
                                            ) : member.accountDisabled ? (
                                                <span className="text-xs text-muted-foreground">
                                                    {translate(locale, 'tenant.members.reactivateDisabled')}
                                                </span>
                                            ) : null}
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
