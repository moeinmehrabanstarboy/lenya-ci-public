import type { ReactNode } from 'react';
import { X } from 'lucide-react';

import { Checkbox } from '@/components/ui/checkbox';
import { Button } from '@/components/ui/button';

type BulkActionToolbarProps = {
    selectedCount: number;
    totalCount: number;
    allSelected: boolean;
    onToggleAll: (selected: boolean) => void;
    onClear: () => void;
    selectionLabel: string;
    totalLabel: string;
    clearLabel: string;
    ariaLabel?: string;
    selectAllAriaLabel?: string;
    children: ReactNode;
};

export default function BulkActionToolbar({
    selectedCount,
    totalCount,
    allSelected,
    onToggleAll,
    onClear,
    selectionLabel,
    totalLabel,
    clearLabel,
    ariaLabel = 'Bulk actions',
    selectAllAriaLabel = 'Select all eligible items',
    children,
}: BulkActionToolbarProps) {
    if (totalCount < 1) return null;

    return (
        <section className="bulk-action-toolbar" aria-label={ariaLabel}>
            <div className="bulk-action-toolbar-selection">
                <Checkbox
                    checked={
                        allSelected
                            ? true
                            : selectedCount > 0
                              ? 'indeterminate'
                              : false
                    }
                    onCheckedChange={(checked) => onToggleAll(checked === true)}
                    aria-label={selectAllAriaLabel}
                />
                <div className="min-w-0">
                    <p
                        className="text-sm font-semibold tabular-nums"
                        role="status"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        {selectionLabel}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {totalLabel}
                    </p>
                </div>
            </div>

            <div className="bulk-action-toolbar-actions">
                {children}
                {selectedCount > 0 ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={onClear}
                    >
                        <X aria-hidden="true" className="size-4" />
                        {clearLabel}
                    </Button>
                ) : null}
            </div>
        </section>
    );
}
