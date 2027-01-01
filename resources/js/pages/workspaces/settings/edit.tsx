import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Copy, Save } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import { useClipboard } from '@/hooks/use-clipboard';
import { toast } from 'sonner';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    workspace: {
        id: number;
        name: string;
        slug: string;
        type: 'business';
        isArchived: boolean;
    };
    canArchive: boolean;
};

export default function EditWorkspaceSettings({
    workspace,
    canArchive,
}: Props) {
    const [archiving, setArchiving] = useState(false);
    const [archiveDialogOpen, setArchiveDialogOpen] = useState(false);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const [, copyText] = useClipboard();
    const form = useForm({ name: workspace.name });
    const validation = useSmartFormValidation(
        form.data,
        {
            name: {
                label: translate(locale, 'workspace.create.field.name'),
                required: true,
                minLength: 1,
                maxLength: 150,
            },
        },
        locale,
    );

    function archiveWorkspace() {
        if (!canArchive || archiving) return;

        setArchiveDialogOpen(false);
        setArchiving(true);
        router.post(
            '/workspaces/' + workspace.id + '/archive',
            {},
            {
                preserveScroll: true,
                onFinish: () => setArchiving(false),
            },
        );
    }

    async function copyWorkspaceLink(): Promise<void> {
        const internalUrl = new URL(
            '/workspaces/' + workspace.id,
            window.location.origin,
        );
        const copied = await copyText(internalUrl.toString());

        if (copied) {
            toast.success(translate(locale, 'workspace.settings.linkCopied'));
            return;
        }

        toast.error(translate(locale, 'workspace.settings.linkCopyFailed'));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (form.processing || form.data.name.trim() === workspace.name) {
            return;
        }

        if (!validation.validate()) {
            window.requestAnimationFrame(() => {
                document
                    .querySelector<HTMLElement>(
                        '#workspace-settings-form [aria-invalid="true"]',
                    )
                    ?.focus();
            });
            return;
        }

        form.patch('/workspaces/' + workspace.id + '/settings', {
            preserveScroll: true,
            onSuccess: () => validation.clearErrors(),
            onError: () => {
                window.requestAnimationFrame(() => {
                    document
                        .querySelector<HTMLElement>(
                            '#workspace-settings-form [aria-invalid="true"]',
                        )
                        ?.focus();
                });
            },
        });
    }

    return (
        <>
            <Head
                title={translate(locale, 'workspace.settings.page.title', {
                    name: workspace.name,
                })}
            />
            <div
                dir={direction}
                className="workspace-command-page workspace-command-page--settings workspace-settings-page mx-auto max-w-3xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={
                        <>{translate(locale, 'workspace.settings.heading')}</>
                    }
                    description={
                        <>
                            {translate(
                                locale,
                                'workspace.settings.description',
                            )}
                        </>
                    }
                    dataTourTarget="workspace-settings-overview"
                    actions={
                        <>
                            <Button variant="ghost" asChild className="-ms-3">
                                <Link href="/dashboard">
                                    {direction === 'rtl' ? (
                                        <ArrowRight
                                            aria-hidden="true"
                                            className="ms-2 size-4"
                                        />
                                    ) : (
                                        <ArrowLeft
                                            aria-hidden="true"
                                            className="me-2 size-4"
                                        />
                                    )}
                                    {translate(
                                        locale,
                                        'workspace.settings.backToDashboard',
                                    )}
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => void copyWorkspaceLink()}
                                data-lenya-tour-target="workspace-settings-copy-link"
                            >
                                <Copy
                                    aria-hidden="true"
                                    className="me-2 size-4"
                                />
                                {translate(
                                    locale,
                                    'workspace.settings.copyLink',
                                )}
                            </Button>
                        </>
                    }
                ></PageContextHeader>

                <BusinessTaskSection
                    className="workspace-settings-form-card"
                    title={translate(locale, 'workspace.settings.rename.title')}
                    description={translate(
                        locale,
                        'workspace.settings.rename.description',
                    )}
                >
                    <form
                        id="workspace-settings-form"
                        data-lenya-tour-target="workspace-settings-rename"
                        noValidate
                        onSubmit={submit}
                        className="workspace-settings-form space-y-5"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="workspace-name">
                                {translate(
                                    locale,
                                    'workspace.settings.name.label',
                                )}
                            </Label>
                            <Input
                                id="workspace-name"
                                value={form.data.name}
                                maxLength={150}
                                required
                                onChange={(event) => {
                                    form.setData('name', event.target.value);
                                    form.clearErrors('name');
                                    validation.clearFieldError('name');
                                }}
                                onBlur={() => validation.validateField('name')}
                                aria-invalid={Boolean(
                                    form.errors.name ?? validation.errors.name,
                                )}
                                aria-describedby={
                                    form.errors.name || validation.errors.name
                                        ? 'workspace-name-error workspace-name-help'
                                        : 'workspace-name-help'
                                }
                            />
                            <p
                                id="workspace-name-help"
                                className="text-xs text-muted-foreground"
                            >
                                {translate(
                                    locale,
                                    'workspace.settings.name.help',
                                )}
                            </p>
                            <InputError
                                id="workspace-name-error"
                                role="alert"
                                message={
                                    form.errors.name ?? validation.errors.name
                                }
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="workspace-slug">
                                {translate(
                                    locale,
                                    'workspace.settings.slug.label',
                                )}
                            </Label>
                            <Input
                                id="workspace-slug"
                                value={workspace.slug}
                                readOnly
                                disabled
                            />
                            <p className="text-xs text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.settings.slug.help',
                                )}
                            </p>
                        </div>

                        <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" asChild>
                                <Link href="/dashboard">
                                    {translate(
                                        locale,
                                        'workspace.settings.cancel',
                                    )}
                                </Link>
                            </Button>
                            <Button
                                type="submit"
                                data-lenya-tour-target="workspace-settings-save"
                                disabled={
                                    form.processing ||
                                    form.data.name.trim() === workspace.name
                                }
                            >
                                <Save
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                {form.processing
                                    ? translate(
                                          locale,
                                          'workspace.settings.saving',
                                      )
                                    : translate(
                                          locale,
                                          'workspace.settings.save',
                                      )}
                            </Button>
                        </div>
                    </form>
                </BusinessTaskSection>

                {canArchive && (
                    <section className="workspace-settings-archive space-y-3 rounded-xl border border-destructive/30 p-5">
                        <div>
                            <h2 className="font-semibold">
                                {translate(
                                    locale,
                                    'workspace.settings.archive.title',
                                )}
                            </h2>
                            <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                {translate(
                                    locale,
                                    'workspace.settings.archive.description',
                                )}
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={archiving}
                            onClick={() => setArchiveDialogOpen(true)}
                        >
                            {archiving
                                ? translate(
                                      locale,
                                      'workspace.settings.archive.loading',
                                  )
                                : translate(
                                      locale,
                                      'workspace.settings.archive.action',
                                  )}
                        </Button>
                    </section>
                )}
                <Dialog
                    open={archiveDialogOpen}
                    onOpenChange={setArchiveDialogOpen}
                >
                    <DialogContent dir={direction} className="sm:max-w-md">
                        <DialogHeader className="text-start">
                            <DialogTitle>
                                {translate(
                                    locale,
                                    'workspace.settings.archive.dialog.title',
                                )}
                            </DialogTitle>
                            <DialogDescription className="leading-7">
                                {translate(
                                    locale,
                                    'workspace.settings.archive.dialog.description',
                                    { name: workspace.name },
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="gap-2 sm:gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={archiving}
                                onClick={() => setArchiveDialogOpen(false)}
                            >
                                {translate(locale, 'workspace.settings.cancel')}
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={archiving}
                                onClick={archiveWorkspace}
                            >
                                {archiving
                                    ? translate(
                                          locale,
                                          'workspace.settings.archive.loading',
                                      )
                                    : translate(
                                          locale,
                                          'workspace.settings.archive.confirm',
                                      )}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}
