import { AlertTriangle, CheckCircle2, X } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { normalizeLocale, translate } from '@/lib/locale';
import { usePage } from '@inertiajs/react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type BulkActionPreviewItem = {
    id: string | number;
    label: string;
    description?: string;
};

type BulkActionConfirmDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    confirmLabel: string;
    cancelLabel: string;
    items: BulkActionPreviewItem[];
    direction?: 'rtl' | 'ltr';
    numberLocale?: string;
    pending?: boolean;
    warning?: string;
    onConfirm: () => void;
};

export default function BulkActionConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    cancelLabel,
    items,
    direction = 'rtl',
    numberLocale,
    pending = false,
    warning,
    onConfirm,
}: BulkActionConfirmDialogProps) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const resolvedNumberLocale =
        numberLocale ?? (locale === 'fa' ? 'fa-IR' : locale);
    const previewItems = items.slice(0, 8);
    const remaining = Math.max(0, items.length - previewItems.length);

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!pending) onOpenChange(nextOpen);
            }}
        >
            <DialogContent
                dir={direction}
                className="bulk-action-confirm-dialog"
            >
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <AlertTriangle
                            aria-hidden="true"
                            className="size-5 text-amber-600"
                        />
                        {title}
                    </DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>

                <div className="bulk-action-preview-summary">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-sm font-medium">
                            {translate(
                                locale,
                                'bulkAction.preview.selectedCount',
                            )}
                        </span>
                        <strong className="tabular-nums">
                            {items.length.toLocaleString(resolvedNumberLocale)}
                        </strong>
                    </div>

                    <ul className="bulk-action-preview-list">
                        {previewItems.map((item) => (
                            <li key={item.id}>
                                <span className="min-w-0 flex-1 truncate">
                                    {item.label}
                                </span>
                                {item.description ? (
                                    <span className="text-xs text-muted-foreground">
                                        {item.description}
                                    </span>
                                ) : null}
                                <CheckCircle2
                                    aria-hidden="true"
                                    className="size-4 shrink-0 text-muted-foreground"
                                />
                            </li>
                        ))}
                    </ul>

                    {remaining > 0 ? (
                        <p className="text-xs text-muted-foreground">
                            {translate(locale, 'bulkAction.preview.moreItems', {
                                count: remaining.toLocaleString(
                                    resolvedNumberLocale,
                                ),
                            })}
                        </p>
                    ) : null}
                </div>

                {warning ? (
                    <p className="bulk-action-preview-warning" role="note">
                        <AlertTriangle
                            aria-hidden="true"
                            className="size-4 shrink-0"
                        />
                        {warning}
                    </p>
                ) : null}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={pending}
                        onClick={() => onOpenChange(false)}
                    >
                        <X aria-hidden="true" className="size-4" />
                        {cancelLabel}
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11"
                        disabled={pending || items.length === 0}
                        aria-busy={pending}
                        onClick={onConfirm}
                    >
                        {pending
                            ? translate(locale, 'bulkAction.preview.processing')
                            : confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
