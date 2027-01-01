import { router, usePage } from '@inertiajs/react';
import { useId } from 'react';
import { Building2, CheckCircle2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { WorkspaceSummary } from '@/types';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    dialogId?: string;
    workspace: WorkspaceSummary | null;
    featureTitle?: string;
};

export default function WorkspaceBranchSetupDialog({
    open,
    onOpenChange,
    dialogId,
    workspace,
    featureTitle,
}: Props) {
    const generatedDialogId = useId();
    const contentId = dialogId ?? generatedDialogId;
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    if (!workspace) return null;

    const branchesUrl = '/workspaces/' + workspace.id + '/branches';
    const canManageBranches =
        workspace.canManageBranches && !workspace.isReadOnly;
    const branchActionLabel = canManageBranches
        ? workspace.branches_count === 0
            ? translate(locale, 'workspace.branchDialog.actionCreate')
            : translate(locale, 'workspace.branchDialog.actionManage')
        : translate(locale, 'workspace.branchDialog.actionView');

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                id={contentId}
                dir={direction}
                className="max-h-[calc(100vh-2rem)] overflow-y-auto sm:max-w-lg"
            >
                <DialogHeader
                    className={direction === 'rtl' ? 'text-right' : 'text-left'}
                >
                    <div className="mb-2 flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Building2 aria-hidden="true" className="size-5" />
                    </div>
                    <DialogTitle
                        className={
                            direction === 'rtl' ? 'text-right' : 'text-left'
                        }
                    >
                        {translate(locale, 'workspace.branchDialog.title')}
                    </DialogTitle>
                    <DialogDescription className="text-right leading-7">
                        {translate(
                            locale,
                            'workspace.branchDialog.description',
                        )}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="rounded-xl border bg-muted/40 p-4">
                        <p className="font-semibold">{workspace.name}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {workspace.branches_count === 0
                                ? translate(
                                      locale,
                                      'workspace.branchDialog.noBranches',
                                  )
                                : translate(
                                      locale,
                                      'workspace.branchDialog.noActiveBranches',
                                  )}
                        </p>
                        {featureTitle ? (
                            <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.branchDialog.featureContext',
                                    { feature: featureTitle },
                                )}
                            </p>
                        ) : null}
                    </div>

                    <ol className="space-y-3 text-sm leading-7">
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>
                                {translate(
                                    locale,
                                    'workspace.branchDialog.step.open',
                                )}
                            </span>
                        </li>
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>
                                {translate(
                                    locale,
                                    'workspace.branchDialog.step.createOrActivate',
                                )}
                            </span>
                        </li>
                        <li className="flex items-start gap-2">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-1 size-4 shrink-0 text-primary"
                            />
                            <span>
                                {translate(
                                    locale,
                                    'workspace.branchDialog.step.reopen',
                                )}
                            </span>
                        </li>
                    </ol>

                    {workspace.isReadOnly ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            {translate(
                                locale,
                                'workspace.branchDialog.readOnly',
                            )}
                        </p>
                    ) : !workspace.canViewBranches ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            {translate(
                                locale,
                                'workspace.branchDialog.noPermission',
                            )}
                        </p>
                    ) : !canManageBranches ? (
                        <p
                            role="note"
                            className="rounded-lg border border-dashed px-3 py-2 text-sm leading-6 text-muted-foreground"
                        >
                            {translate(
                                locale,
                                'workspace.branchDialog.viewOnly',
                            )}
                        </p>
                    ) : null}
                </div>

                <DialogFooter className="gap-2 sm:gap-2">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            {translate(
                                locale,
                                'workspace.branchDialog.dismiss',
                            )}
                        </Button>
                    </DialogClose>
                    {workspace.canViewBranches && (
                        <Button
                            type="button"
                            onClick={() => {
                                onOpenChange(false);
                                router.visit(branchesUrl, {
                                    preserveScroll: false,
                                    preserveState: false,
                                });
                            }}
                        >
                            {branchActionLabel}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
