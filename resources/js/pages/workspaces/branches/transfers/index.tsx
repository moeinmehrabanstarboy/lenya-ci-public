import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { hasGs1SupplementalMetadata } from '@/lib/universal-scanner-core.mjs';
import {
    ArrowRight,
    ArrowLeftRight,
    Check,
    ClipboardList,
    Package,
    Plus,
    ScanLine,
    Send,
    X,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import InputError from '@/components/input-error';
import { useSmartFormValidation } from '@/hooks/use-smart-form-validation';
import type { SmartFormSchema } from '@/lib/smart-form-validation';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';

type Status =
    | 'draft'
    | 'requested'
    | 'approved'
    | 'in_transit'
    | 'received'
    | 'completed'
    | 'rejected'
    | 'cancelled';

type TransferItem = {
    product_id: number;
    source_warehouse_id: number;
    destination_warehouse_id: number;
    quantity: string;
    traceability?: {
        kind: 'lot' | 'serial';
        identifier: string;
        quantity: string;
    }[];
    product_name?: string;
    sku?: string;
    source_warehouse_name?: string;
    destination_warehouse_name?: string;
};

type Transfer = {
    id: number;
    reference: string;
    status: Status;
    reason: string;
    notes: string | null;
    created_at: string;
    requested_at: string | null;
    approved_at: string | null;
    shipped_at: string | null;
    received_at: string | null;
    completed_at: string | null;
    source_branch_id: number;
    destination_branch_id: number;
    source_branch_name: string;
    destination_branch_name: string;
    items: TransferItem[];
};

type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    branch: { id: number; name: string; code: string; workspace_id: number };
    transfers: Page<Transfer>;
    canManage: boolean;
    canCreate: boolean;
    canAdvance: boolean;
    destinationBranches: { id: number; name: string }[];
    sourceWarehouses: { id: number; code: string; name: string }[];
    destinationWarehouses: {
        id: number;
        branch_id: number;
        code: string;
        name: string;
        branch_name: string;
    }[];
    products: { id: number; sku: string; name: string; unit: string }[];
    filters: { search: string; status: Status | 'all' };
};

type DraftTraceability = {
    raw_value: string;
    quantity: string;
    format: string | null;
    kind: 'lot' | 'serial';
    identifier: string;
};

type DraftItem = {
    product_id: number | '';
    source_warehouse_id: number | '';
    destination_warehouse_id: number | '';
    quantity: string;
    traceability: DraftTraceability[];
};

const emptyItem = (): DraftItem => ({
    product_id: '',
    source_warehouse_id: '',
    destination_warehouse_id: '',
    quantity: '',
    traceability: [],
});

export default function BranchTransfersPage({
    branch,
    transfers,
    canManage,
    canCreate,
    canAdvance,
    destinationBranches,
    sourceWarehouses,
    destinationWarehouses,
    products,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState<Status | 'all'>(filters.status);
    const [notice, setNotice] = useState('');
    const [scannerOpen, setScannerOpen] = useState(false);
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const direction = localeDirection(locale);
    const numberLocale = locale === 'fa' ? 'fa-IR' : locale;
    const formatNumber = (value: number) => value.toLocaleString(numberLocale);
    const statusLabels: Record<Status, string> = {
        draft: translate(locale, 'branchTransferPage.statusDraft'),
        requested: translate(locale, 'branchTransferPage.statusRequested'),
        approved: translate(locale, 'branchTransferPage.statusApproved'),
        in_transit: translate(locale, 'branchTransferPage.statusInTransit'),
        received: translate(locale, 'branchTransferPage.statusReceived'),
        completed: translate(locale, 'branchTransferPage.statusCompleted'),
        rejected: translate(locale, 'branchTransferPage.statusRejected'),
        cancelled: translate(locale, 'branchTransferPage.statusCancelled'),
    };
    const formatDateTime = (value: string) =>
        locale === 'fa'
            ? formatPersianDateTime(value)
            : new Intl.DateTimeFormat(locale, {
                  dateStyle: 'medium',
                  timeStyle: 'short',
              }).format(new Date(value));
    const form = useForm({
        destination_branch_id: 0,
        idempotency_key: '',
        reason: '',
        notes: '',
        items: [emptyItem()],
    });
    const validationValues = useMemo(() => {
        const values: Record<string, string> = {
            destination_branch_id: String(
                form.data.destination_branch_id || '',
            ),
            reason: form.data.reason,
            notes: form.data.notes,
        };

        form.data.items.forEach((item, index) => {
            values[`items.${index}.product_id`] = String(item.product_id || '');
            values[`items.${index}.source_warehouse_id`] = String(
                item.source_warehouse_id || '',
            );
            values[`items.${index}.destination_warehouse_id`] = String(
                item.destination_warehouse_id || '',
            );
            values[`items.${index}.quantity`] = item.quantity;
        });

        return values;
    }, [form.data]);
    const validationSchema = useMemo(() => {
        const schema: SmartFormSchema<Record<string, string>> = {
            destination_branch_id: {
                label: translate(
                    locale,
                    'branchTransfers.field.destinationBranch',
                ),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            },
            reason: {
                label: translate(locale, 'branchTransfers.field.reason'),
                required: true,
                maxLength: 2000,
            },
            notes: {
                label: translate(locale, 'branchTransfers.field.notes'),
                maxLength: 5000,
            },
        };

        form.data.items.forEach((_, index) => {
            schema[`items.${index}.product_id`] = {
                label: translate(locale, 'branchTransfers.field.product'),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`items.${index}.source_warehouse_id`] = {
                label: translate(
                    locale,
                    'branchTransfers.field.sourceWarehouse',
                ),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`items.${index}.destination_warehouse_id`] = {
                label: translate(
                    locale,
                    'branchTransfers.field.destinationWarehouse',
                ),
                type: 'number',
                integer: true,
                required: true,
                min: 1,
            };
            schema[`items.${index}.quantity`] = {
                label: translate(locale, 'branchTransfers.field.quantity'),
                type: 'number',
                required: true,
                min: 0.0001,
                decimalPlaces: 4,
            };
        });

        return schema;
    }, [form.data.items.length, locale]);
    const validation = useSmartFormValidation(
        validationValues,
        validationSchema,
        locale,
    );
    const transferServerErrors = form.errors as Record<
        string,
        string | undefined
    >;

    const quantityUnits = (value: string): number => {
        const normalized = value.trim();
        if (!/^\d+(?:\.\d{1,4})?$/u.test(normalized)) return 0;
        const [whole, fraction = ''] = normalized.split('.');
        return Number(whole) * 10000 + Number((fraction + '0000').slice(0, 4));
    };

    const formatQuantityUnits = (value: number): string => {
        const safe = Math.max(0, Math.floor(value));
        return (
            Math.floor(safe / 10000) +
            '.' +
            String(safe % 10000).padStart(4, '0')
        );
    };

    function applyScannedTransferItems(scanned: ScanQueueItem[]): void {
        type ScannedProductGroup = {
            quantityUnits: number;
            traceability: DraftTraceability[];
            traceable: boolean;
        };

        const grouped = new Map<number, ScannedProductGroup>();
        let skipped = 0;
        let invalidTraceability = false;
        let mixedTraceability = false;
        let duplicateSerial = false;

        for (const item of scanned) {
            if (item.status !== 'matched' || !item.productId) {
                skipped += 1;
                continue;
            }

            const productId = Number(item.productId);
            if (
                !Number.isSafeInteger(productId) ||
                productId < 1 ||
                !products.some((product) => product.id === productId)
            ) {
                skipped += 1;
                continue;
            }

            const scannedUnits = quantityUnits(item.quantity);
            if (scannedUnits < 1 || !Number.isSafeInteger(scannedUnits)) {
                skipped += 1;
                continue;
            }

            const gs1 = item.gs1;
            const traceable = hasGs1SupplementalMetadata(gs1);
            let traceabilityScan: DraftTraceability | null = null;

            if (traceable) {
                const serial =
                    typeof gs1?.['21'] === 'string' ? gs1['21'] : null;
                const lot = typeof gs1?.['10'] === 'string' ? gs1['10'] : null;
                const hasGtin = ['01', '02', '03'].some(
                    (ai) => typeof gs1?.[ai] === 'string' && gs1[ai] !== '',
                );
                const code = item.scannedCodes.find(
                    (candidate) => candidate.value.trim() !== '',
                ) ?? {
                    value: item.barcode,
                    format: item.format,
                };

                if ((!serial && !lot) || !hasGtin || !code.value.trim()) {
                    invalidTraceability = true;
                    break;
                }

                traceabilityScan = {
                    raw_value: code.value,
                    quantity: item.quantity,
                    format: code.format,
                    kind: serial ? 'serial' : 'lot',
                    identifier: serial ?? lot ?? '',
                };
            }

            const existing = grouped.get(productId);
            if (existing && existing.traceable !== traceable) {
                mixedTraceability = true;
                break;
            }

            if (existing) {
                if (
                    traceabilityScan?.kind === 'serial' &&
                    existing.traceability.some(
                        (entry) =>
                            entry.kind === 'serial' &&
                            entry.identifier === traceabilityScan.identifier,
                    )
                ) {
                    duplicateSerial = true;
                    break;
                }
                existing.quantityUnits += scannedUnits;
                if (traceabilityScan) {
                    existing.traceability.push(traceabilityScan);
                }
            } else {
                grouped.set(productId, {
                    quantityUnits: scannedUnits,
                    traceability: traceabilityScan ? [traceabilityScan] : [],
                    traceable,
                });
            }
        }

        if (invalidTraceability || mixedTraceability || duplicateSerial) {
            setNotice(
                translate(
                    locale,
                    duplicateSerial
                        ? 'branchTransferPage.scan.notice.duplicateSerial'
                        : invalidTraceability
                          ? 'branchTransferPage.scan.notice.invalidTraceability'
                          : 'branchTransferPage.scan.notice.mixedTraceability',
                ),
            );
            setScannerOpen(false);
            return;
        }

        if (grouped.size === 0) {
            setNotice(
                translate(locale, 'branchTransferPage.scan.notice.empty'),
            );
            setScannerOpen(false);
            return;
        }

        const next = form.data.items.map((item) => ({
            ...item,
            traceability: [...item.traceability],
        }));
        let added = 0;
        let merged = 0;
        let capacitySkipped = 0;
        let incompatibleExisting = false;

        for (const [productId, group] of grouped) {
            let targetIndex = next.findIndex(
                (item) =>
                    item.product_id === productId &&
                    item.source_warehouse_id === '' &&
                    item.destination_warehouse_id === '',
            );

            if (targetIndex < 0) {
                const matchingRows = next
                    .map((item, index) => ({ item, index }))
                    .filter(({ item }) => item.product_id === productId);
                if (matchingRows.length === 1) {
                    targetIndex = matchingRows[0].index;
                }
            }

            if (targetIndex >= 0) {
                const existing = next[targetIndex];
                const existingUnits = quantityUnits(existing.quantity);
                const existingTraceable = existing.traceability.length > 0;

                if (
                    (existingUnits > 0 &&
                        existingTraceable !== group.traceable) ||
                    (existingTraceable && !group.traceable)
                ) {
                    incompatibleExisting = true;
                    break;
                }

                const combinedTraceability = [
                    ...existing.traceability,
                    ...group.traceability,
                ];
                const serials = combinedTraceability
                    .filter((entry) => entry.kind === 'serial')
                    .map((entry) => entry.identifier);
                if (new Set(serials).size !== serials.length) {
                    duplicateSerial = true;
                    incompatibleExisting = true;
                    break;
                }

                next[targetIndex] = {
                    ...existing,
                    quantity: formatQuantityUnits(
                        existingUnits + group.quantityUnits,
                    ),
                    traceability: combinedTraceability,
                };
                merged += 1;
                continue;
            }

            const emptyIndex = next.findIndex(
                (item) =>
                    item.product_id === '' &&
                    item.source_warehouse_id === '' &&
                    item.destination_warehouse_id === '',
            );
            const newItem: DraftItem = {
                ...emptyItem(),
                product_id: productId,
                quantity: formatQuantityUnits(group.quantityUnits),
                traceability: group.traceability,
            };

            if (emptyIndex >= 0) {
                next[emptyIndex] = newItem;
                added += 1;
            } else if (next.length < 100) {
                next.push(newItem);
                added += 1;
            } else {
                capacitySkipped += 1;
            }
        }

        if (incompatibleExisting) {
            setNotice(
                translate(
                    locale,
                    duplicateSerial
                        ? 'branchTransferPage.scan.notice.duplicateSerial'
                        : 'branchTransferPage.scan.notice.mixedTraceability',
                ),
            );
            setScannerOpen(false);
            return;
        }

        form.setData('items', next);
        form.clearErrors('items');
        validation.clearErrors();

        const scanNotices = [
            ...(added > 0
                ? [
                      translate(
                          locale,
                          'branchTransferPage.scan.notice.added',
                          {
                              count: added.toLocaleString(numberLocale),
                          },
                      ),
                  ]
                : []),
            ...(merged > 0
                ? [
                      translate(
                          locale,
                          'branchTransferPage.scan.notice.merged',
                          {
                              count: merged.toLocaleString(numberLocale),
                          },
                      ),
                  ]
                : []),
            ...(skipped + capacitySkipped > 0
                ? [
                      translate(
                          locale,
                          'branchTransferPage.scan.notice.skipped',
                          {
                              count: (skipped + capacitySkipped).toLocaleString(
                                  numberLocale,
                              ),
                          },
                      ),
                  ]
                : []),
            ...(Array.from(grouped.values()).some((group) => group.traceable)
                ? [
                      translate(
                          locale,
                          'branchTransferPage.scan.notice.traceabilitySelected',
                      ),
                  ]
                : []),
            translate(
                locale,
                'branchTransferPage.scan.notice.warehouseReminder',
            ),
        ];
        setNotice(scanNotices.join(' '));
        setScannerOpen(false);
    }

    function itemFieldError(
        index: number,
        field: keyof DraftItem,
    ): string | undefined {
        return (
            transferServerErrors[`items.${index}.${field}`] ??
            validation.errors[`items.${index}.${field}`]
        );
    }

    function focusFirstInvalid(): void {
        window.requestAnimationFrame(() => {
            document
                .querySelector<HTMLElement>(
                    '#branch-transfer-create-form [aria-invalid="true"]',
                )
                ?.focus();
        });
    }

    function applyFilters() {
        router.get(
            '/branches/' + branch.id + '/transfers',
            {
                search: search.trim(),
                status: status === 'all' ? '' : status,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function updateItem(index: number, patch: Partial<DraftItem>) {
        form.setData(
            'items',
            form.data.items.map((item, current) =>
                current === index ? { ...item, ...patch } : item,
            ),
        );
        form.clearErrors('items');
        Object.keys(patch).forEach((field) => {
            validation.clearFieldError(
                `items.${index}.${field}` as keyof typeof validationValues,
            );
        });
    }

    function submitDraft(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canCreate || form.processing) return;

        if (!validation.validate()) {
            focusFirstInvalid();
            return;
        }

        if (form.data.items.length > 100) {
            form.setError(
                'items',
                translate(locale, 'branchTransfers.validation.maxItems'),
            );
            focusFirstInvalid();
            return;
        }

        const duplicateItemIndex = form.data.items.findIndex(
            (item, index, items) => {
                if (
                    !item.product_id ||
                    !item.source_warehouse_id ||
                    !item.destination_warehouse_id
                ) {
                    return false;
                }

                return (
                    items.findIndex(
                        (candidate) =>
                            candidate.product_id === item.product_id &&
                            candidate.source_warehouse_id ===
                                item.source_warehouse_id &&
                            candidate.destination_warehouse_id ===
                                item.destination_warehouse_id,
                    ) !== index
                );
            },
        );

        if (duplicateItemIndex >= 0) {
            form.setError(
                'items',
                translate(locale, 'branchTransfers.validation.duplicateItem'),
            );
            focusFirstInvalid();
            return;
        }

        form.transform((data) => ({
            ...data,
            idempotency_key: crypto.randomUUID(),
            items: data.items.map((item) => ({
                ...item,
                traceability: item.traceability.map(
                    ({ raw_value, quantity, format }) => ({
                        raw_value,
                        quantity,
                        format,
                    }),
                ),
            })),
        }));
        form.post('/branches/' + branch.id + '/transfers', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.setData('items', [emptyItem()]);
                validation.clearErrors();
                setNotice(
                    translate(locale, 'branchTransferPage.noticeDraftSaved'),
                );
            },
            onError: () => {
                setNotice(
                    translate(locale, 'branchTransferPage.noticeCreateFailed'),
                );
                focusFirstInvalid();
            },
        });
    }

    function performAction(
        transfer: Transfer,
        action:
            | 'request'
            | 'approve'
            | 'reject'
            | 'ship'
            | 'receive'
            | 'complete'
            | 'cancel',
    ) {
        const labels = {
            request: translate(locale, 'branchTransferPage.confirmRequest'),
            approve: translate(locale, 'branchTransferPage.confirmApprove'),
            reject: translate(locale, 'branchTransferPage.promptReject'),
            ship: translate(locale, 'branchTransferPage.confirmShip'),
            receive: translate(locale, 'branchTransferPage.confirmReceive'),
            complete: translate(locale, 'branchTransferPage.confirmComplete'),
            cancel: translate(locale, 'branchTransferPage.promptCancel'),
        };

        const needsReason = action === 'reject' || action === 'cancel';
        const confirmed = needsReason
            ? window.prompt(labels[action])
            : window.confirm(labels[action]);

        if (needsReason && (typeof confirmed !== 'string' || !confirmed.trim()))
            return;
        if (!needsReason && !confirmed) return;
        if (needsReason && String(confirmed).trim().length > 2000) {
            setNotice(
                translate(locale, 'branchTransfers.validation.reasonMax'),
            );
            return;
        }

        const url =
            '/branches/' +
            branch.id +
            '/transfers/' +
            transfer.id +
            '/' +
            action;
        router.post(
            url,
            needsReason ? { reason: String(confirmed).trim() } : {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        translate(
                            locale,
                            'branchTransferPage.noticeActionUpdated',
                            {
                                reference: transfer.reference,
                            },
                        ),
                    ),
                onError: () =>
                    setNotice(
                        translate(
                            locale,
                            'branchTransferPage.noticeActionFailed',
                        ),
                    ),
            },
        );
    }

    function actionButtons(transfer: Transfer) {
        if (!canManage) return null;

        const source = transfer.source_branch_id === branch.id;
        const destination = transfer.destination_branch_id === branch.id;
        const buttons = [];

        if (source && transfer.status === 'draft') {
            if (canAdvance)
                buttons.push(
                    <Button
                        key="request"
                        size="sm"
                        className="min-h-11"
                        onClick={() => performAction(transfer, 'request')}
                    >
                        <Send aria-hidden="true" className="me-1 size-4" />
                        {translate(locale, 'branchTransferPage.actionRequest')}
                    </Button>,
                );
            buttons.push(
                <Button
                    key="cancel"
                    size="sm"
                    className="min-h-11"
                    variant="outline"
                    onClick={() => performAction(transfer, 'cancel')}
                >
                    <X aria-hidden="true" className="me-1 size-4" />
                    {translate(locale, 'branchTransferPage.actionCancel')}
                </Button>,
            );
        }
        if (destination && transfer.status === 'requested') {
            if (canAdvance)
                buttons.push(
                    <Button
                        key="approve"
                        size="sm"
                        className="min-h-11"
                        onClick={() => performAction(transfer, 'approve')}
                    >
                        <Check aria-hidden="true" className="me-1 size-4" />
                        {translate(locale, 'branchTransferPage.actionApprove')}
                    </Button>,
                );
            buttons.push(
                <Button
                    key="reject"
                    size="sm"
                    className="min-h-11"
                    variant="destructive"
                    onClick={() => performAction(transfer, 'reject')}
                >
                    <X aria-hidden="true" className="me-1 size-4" />
                    {translate(locale, 'branchTransferPage.actionReject')}
                </Button>,
            );
        }
        if (source && transfer.status === 'approved' && canAdvance) {
            buttons.push(
                <Button
                    key="ship"
                    size="sm"
                    className="min-h-11"
                    onClick={() => performAction(transfer, 'ship')}
                >
                    <Package aria-hidden="true" className="me-1 size-4" />
                    {translate(locale, 'branchTransferPage.actionShip')}
                </Button>,
            );
        }
        if (destination && transfer.status === 'in_transit') {
            buttons.push(
                <Button
                    key="receive"
                    size="sm"
                    className="min-h-11"
                    onClick={() => performAction(transfer, 'receive')}
                >
                    <Check aria-hidden="true" className="me-1 size-4" />
                    {translate(locale, 'branchTransferPage.actionReceive')}
                </Button>,
            );
        }
        if (destination && transfer.status === 'received') {
            buttons.push(
                <Button
                    key="complete"
                    size="sm"
                    className="min-h-11"
                    onClick={() => performAction(transfer, 'complete')}
                >
                    {translate(locale, 'branchTransferPage.actionComplete')}
                </Button>,
            );
        }

        return buttons.length ? (
            <div className="flex flex-wrap gap-2">{buttons}</div>
        ) : null;
    }

    return (
        <>
            <Head
                title={translate(locale, 'branchTransferPage.pageTitle', {
                    branch: branch.name,
                })}
            />
            <div
                dir={direction}
                className="workspace-branch-transfers-page mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={
                        <>{translate(locale, 'branchTransferPage.heading')}</>
                    }
                    description={
                        <>
                            {translate(locale, 'branchTransferPage.subtitle', {
                                branch: branch.name,
                            })}
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href={'/workspaces'}
                                className="mb-3 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                            >
                                <ArrowRight
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {translate(locale, 'branchTransferPage.back')}
                            </Link>
                        </>
                    }
                    eyebrow={
                        <>
                            {translate(
                                locale,
                                'branchTransferPage.branchCode',
                                { code: branch.code },
                            )}
                        </>
                    }
                    dataTourTarget="workspace-overview"
                    actions={
                        <>
                            <Button type="button" variant="outline" asChild>
                                <Link
                                    href={
                                        '/workspaces/' +
                                        branch.workspace_id +
                                        '/branches'
                                    }
                                >
                                    <ArrowLeftRight
                                        aria-hidden="true"
                                        className="me-2 size-4"
                                    />
                                    {translate(
                                        locale,
                                        'branchTransferPage.branches',
                                    )}
                                </Link>
                            </Button>
                        </>
                    }
                ></PageContextHeader>

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                    >
                        {notice}
                    </p>
                )}

                {canCreate && (
                    <BusinessTaskSection
                        className="workspace-branch-transfers-panel"
                        title={translate(
                            locale,
                            'branchTransferPage.createTitle',
                        )}
                        description={translate(
                            locale,
                            'branchTransferPage.createDescription',
                        )}
                    >
                        <form
                            id="branch-transfer-create-form"
                            data-lenya-tour-target="workspace-actions"
                            noValidate
                            onSubmit={submitDraft}
                            className="space-y-5"
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="transfer-destination">
                                        {translate(
                                            locale,
                                            'branchTransfers.field.destinationBranch',
                                        )}
                                    </Label>
                                    <select
                                        id="transfer-destination"
                                        value={
                                            form.data.destination_branch_id ||
                                            ''
                                        }
                                        onChange={(event) => {
                                            form.setData(
                                                'destination_branch_id',
                                                Number(event.target.value),
                                            );
                                            form.setData(
                                                'items',
                                                form.data.items.map((item) => ({
                                                    ...item,
                                                    destination_warehouse_id:
                                                        '',
                                                })),
                                            );
                                            form.clearErrors();
                                            validation.clearErrors();
                                        }}
                                        onBlur={() =>
                                            validation.validateField(
                                                'destination_branch_id',
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            form.errors.destination_branch_id ??
                                            validation.errors
                                                .destination_branch_id,
                                        )}
                                        aria-describedby={
                                            form.errors.destination_branch_id ||
                                            validation.errors
                                                .destination_branch_id
                                                ? 'transfer-destination-error'
                                                : undefined
                                        }
                                        className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">
                                            {translate(
                                                locale,
                                                'branchTransferPage.selectDestination',
                                            )}
                                        </option>
                                        {destinationBranches.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id="transfer-destination-error"
                                        role="alert"
                                        message={
                                            form.errors.destination_branch_id ??
                                            validation.errors
                                                .destination_branch_id
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="transfer-reason">
                                        {translate(
                                            locale,
                                            'branchTransfers.field.reason',
                                        )}
                                    </Label>
                                    <Input
                                        id="transfer-reason"
                                        value={form.data.reason}
                                        onChange={(event) => {
                                            form.setData(
                                                'reason',
                                                event.target.value,
                                            );
                                            form.clearErrors('reason');
                                            validation.clearFieldError(
                                                'reason',
                                            );
                                        }}
                                        onBlur={() =>
                                            validation.validateField('reason')
                                        }
                                        required
                                        maxLength={2000}
                                        aria-invalid={Boolean(
                                            form.errors.reason ??
                                            validation.errors.reason,
                                        )}
                                        aria-describedby={
                                            form.errors.reason ||
                                            validation.errors.reason
                                                ? 'transfer-reason-error'
                                                : undefined
                                        }
                                    />
                                    <InputError
                                        id="transfer-reason-error"
                                        role="alert"
                                        message={
                                            form.errors.reason ??
                                            validation.errors.reason
                                        }
                                    />
                                </div>
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="transfer-notes">
                                        {translate(
                                            locale,
                                            'branchTransfers.field.notes',
                                        )}
                                    </Label>
                                    <textarea
                                        id="transfer-notes"
                                        rows={2}
                                        value={form.data.notes}
                                        onChange={(event) => {
                                            form.setData(
                                                'notes',
                                                event.target.value,
                                            );
                                            form.clearErrors('notes');
                                            validation.clearFieldError('notes');
                                        }}
                                        onBlur={() =>
                                            validation.validateField('notes')
                                        }
                                        maxLength={5000}
                                        aria-invalid={Boolean(
                                            form.errors.notes ??
                                            validation.errors.notes,
                                        )}
                                        aria-describedby={
                                            form.errors.notes ||
                                            validation.errors.notes
                                                ? 'transfer-notes-error'
                                                : undefined
                                        }
                                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                    />
                                    <InputError
                                        id="transfer-notes-error"
                                        role="alert"
                                        message={
                                            form.errors.notes ??
                                            validation.errors.notes
                                        }
                                    />
                                </div>
                            </div>

                            <div
                                id="branch-transfer-items"
                                tabIndex={
                                    transferServerErrors.items ? -1 : undefined
                                }
                                aria-invalid={Boolean(
                                    transferServerErrors.items,
                                )}
                                aria-describedby={
                                    transferServerErrors.items
                                        ? 'branch-transfer-items-error'
                                        : undefined
                                }
                                className="space-y-3"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="font-medium">
                                        {translate(
                                            locale,
                                            'branchTransfers.field.items',
                                        )}
                                    </h3>
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        variant="outline"
                                        disabled={
                                            form.processing ||
                                            form.data.items.length >= 100
                                        }
                                        onClick={() => setScannerOpen(true)}
                                    >
                                        <ScanLine
                                            aria-hidden="true"
                                            className="me-1 size-4"
                                        />
                                        {translate(
                                            locale,
                                            'branchTransferPage.scan.addItems',
                                        )}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11"
                                        variant="outline"
                                        disabled={form.data.items.length >= 100}
                                        onClick={() => {
                                            form.setData('items', [
                                                ...form.data.items,
                                                emptyItem(),
                                            ]);
                                            form.clearErrors();
                                            validation.clearErrors();
                                        }}
                                    >
                                        <Plus
                                            aria-hidden="true"
                                            className="me-1 size-4"
                                        />
                                        {translate(
                                            locale,
                                            'branchTransferPage.addItem',
                                        )}
                                    </Button>
                                    <span
                                        className="text-xs text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        {formatNumber(form.data.items.length)}/
                                        {formatNumber(100)}
                                    </span>
                                </div>
                                <InputError
                                    id="branch-transfer-items-error"
                                    role="alert"
                                    message={transferServerErrors.items}
                                />
                                {form.data.items.map((item, index) => {
                                    const targetWarehouses =
                                        destinationWarehouses.filter(
                                            (warehouse) =>
                                                warehouse.branch_id ===
                                                form.data.destination_branch_id,
                                        );
                                    const itemServerError =
                                        transferServerErrors[`items.${index}`];
                                    const productError =
                                        itemFieldError(index, 'product_id') ??
                                        itemServerError;
                                    const sourceWarehouseError = itemFieldError(
                                        index,
                                        'source_warehouse_id',
                                    );
                                    const destinationWarehouseError =
                                        itemFieldError(
                                            index,
                                            'destination_warehouse_id',
                                        );
                                    const quantityError = itemFieldError(
                                        index,
                                        'quantity',
                                    );
                                    return (
                                        <div
                                            key={index}
                                            role="group"
                                            aria-label={translate(
                                                locale,
                                                'branchTransferPage.itemAriaLabel',
                                                {
                                                    number: formatNumber(
                                                        index + 1,
                                                    ),
                                                },
                                            )}
                                            tabIndex={
                                                itemServerError ? -1 : undefined
                                            }
                                            aria-invalid={Boolean(
                                                itemServerError,
                                            )}
                                            aria-describedby={
                                                itemServerError
                                                    ? `transfer-item-error-${index}`
                                                    : undefined
                                            }
                                            className="workspace-branch-transfer-item rounded-lg border p-3"
                                        >
                                            <div className="mb-3 flex items-center justify-between">
                                                <p className="text-sm font-medium">
                                                    {translate(
                                                        locale,
                                                        'branchTransferPage.itemLabel',
                                                        {
                                                            number: formatNumber(
                                                                index + 1,
                                                            ),
                                                        },
                                                    )}
                                                </p>
                                                {form.data.items.length > 1 && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="min-h-11"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            form.setData(
                                                                'items',
                                                                form.data.items.filter(
                                                                    (
                                                                        _,
                                                                        current,
                                                                    ) =>
                                                                        current !==
                                                                        index,
                                                                ),
                                                            );
                                                            form.clearErrors();
                                                            validation.clearErrors();
                                                        }}
                                                    >
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.removeItem',
                                                        )}
                                                    </Button>
                                                )}
                                            </div>
                                            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                                                <div className="space-y-1">
                                                    <Label
                                                        htmlFor={
                                                            'transfer-product-' +
                                                            index
                                                        }
                                                    >
                                                        {translate(
                                                            locale,
                                                            'branchTransfers.field.product',
                                                        )}
                                                    </Label>
                                                    <select
                                                        id={
                                                            'transfer-product-' +
                                                            index
                                                        }
                                                        value={item.product_id}
                                                        onChange={(event) =>
                                                            updateItem(index, {
                                                                product_id:
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ) || '',
                                                            })
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                `items.${index}.product_id` as keyof typeof validationValues,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            productError,
                                                        )}
                                                        aria-describedby={
                                                            productError
                                                                ? `transfer-product-error-${index}`
                                                                : undefined
                                                        }
                                                        required
                                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                    >
                                                        <option value="">
                                                            {translate(
                                                                locale,
                                                                'branchTransferPage.selectProduct',
                                                            )}
                                                        </option>
                                                        {products.map(
                                                            (product) => (
                                                                <option
                                                                    key={
                                                                        product.id
                                                                    }
                                                                    value={
                                                                        product.id
                                                                    }
                                                                >
                                                                    {
                                                                        product.name
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        product.sku
                                                                    }
                                                                    )
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`transfer-product-error-${index}`}
                                                        role="alert"
                                                        message={productError}
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label
                                                        htmlFor={
                                                            'transfer-source-' +
                                                            index
                                                        }
                                                    >
                                                        {translate(
                                                            locale,
                                                            'branchTransfers.field.sourceWarehouse',
                                                        )}
                                                    </Label>
                                                    <select
                                                        id={
                                                            'transfer-source-' +
                                                            index
                                                        }
                                                        value={
                                                            item.source_warehouse_id
                                                        }
                                                        onChange={(event) =>
                                                            updateItem(index, {
                                                                source_warehouse_id:
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ) || '',
                                                            })
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                `items.${index}.source_warehouse_id` as keyof typeof validationValues,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            sourceWarehouseError,
                                                        )}
                                                        aria-describedby={
                                                            sourceWarehouseError
                                                                ? `transfer-source-error-${index}`
                                                                : undefined
                                                        }
                                                        required
                                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                    >
                                                        <option value="">
                                                            {translate(
                                                                locale,
                                                                'branchTransferPage.selectWarehouse',
                                                            )}
                                                        </option>
                                                        {sourceWarehouses.map(
                                                            (warehouse) => (
                                                                <option
                                                                    key={
                                                                        warehouse.id
                                                                    }
                                                                    value={
                                                                        warehouse.id
                                                                    }
                                                                >
                                                                    {
                                                                        warehouse.name
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        warehouse.code
                                                                    }
                                                                    )
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`transfer-source-error-${index}`}
                                                        role="alert"
                                                        message={
                                                            sourceWarehouseError
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label
                                                        htmlFor={
                                                            'transfer-dest-warehouse-' +
                                                            index
                                                        }
                                                    >
                                                        {translate(
                                                            locale,
                                                            'branchTransfers.field.destinationWarehouse',
                                                        )}
                                                    </Label>
                                                    <select
                                                        id={
                                                            'transfer-dest-warehouse-' +
                                                            index
                                                        }
                                                        value={
                                                            item.destination_warehouse_id
                                                        }
                                                        onChange={(event) =>
                                                            updateItem(index, {
                                                                destination_warehouse_id:
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ) || '',
                                                            })
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                `items.${index}.destination_warehouse_id` as keyof typeof validationValues,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            destinationWarehouseError,
                                                        )}
                                                        aria-describedby={
                                                            destinationWarehouseError
                                                                ? `transfer-destination-warehouse-error-${index}`
                                                                : undefined
                                                        }
                                                        required
                                                        disabled={
                                                            !form.data
                                                                .destination_branch_id
                                                        }
                                                        className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                    >
                                                        <option value="">
                                                            {translate(
                                                                locale,
                                                                'branchTransferPage.selectWarehouse',
                                                            )}
                                                        </option>
                                                        {targetWarehouses.map(
                                                            (warehouse) => (
                                                                <option
                                                                    key={
                                                                        warehouse.id
                                                                    }
                                                                    value={
                                                                        warehouse.id
                                                                    }
                                                                >
                                                                    {
                                                                        warehouse.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <InputError
                                                        id={`transfer-destination-warehouse-error-${index}`}
                                                        role="alert"
                                                        message={
                                                            destinationWarehouseError
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label
                                                        htmlFor={
                                                            'transfer-quantity-' +
                                                            index
                                                        }
                                                    >
                                                        {translate(
                                                            locale,
                                                            'branchTransfers.field.quantity',
                                                        )}
                                                    </Label>
                                                    <Input
                                                        id={
                                                            'transfer-quantity-' +
                                                            index
                                                        }
                                                        inputMode="decimal"
                                                        readOnly={
                                                            item.traceability
                                                                .length > 0
                                                        }
                                                        value={item.quantity}
                                                        onChange={(event) =>
                                                            updateItem(index, {
                                                                quantity:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                        onBlur={() =>
                                                            validation.validateField(
                                                                `items.${index}.quantity` as keyof typeof validationValues,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            quantityError,
                                                        )}
                                                        aria-describedby={
                                                            quantityError
                                                                ? `transfer-quantity-error-${index}`
                                                                : undefined
                                                        }
                                                        required
                                                        placeholder={translate(
                                                            locale,
                                                            'branchTransferPage.quantityPlaceholder',
                                                        )}
                                                    />
                                                    <InputError
                                                        id={`transfer-quantity-error-${index}`}
                                                        role="alert"
                                                        message={quantityError}
                                                    />
                                                    {item.traceability.length >
                                                        0 && (
                                                        <div
                                                            className="space-y-1 rounded-md bg-muted/40 p-2 text-xs"
                                                            aria-live="polite"
                                                        >
                                                            {item.traceability.map(
                                                                (entry) => (
                                                                    <p
                                                                        key={
                                                                            entry.kind +
                                                                            ':' +
                                                                            entry.identifier
                                                                        }
                                                                        className="break-all"
                                                                    >
                                                                        {translate(
                                                                            locale,
                                                                            entry.kind ===
                                                                                'serial'
                                                                                ? 'branchTransferPage.scan.kind.serial'
                                                                                : 'branchTransferPage.scan.kind.lot',
                                                                        )}
                                                                        :{' '}
                                                                        {
                                                                            entry.identifier
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {formatNumber(
                                                                            quantityUnits(
                                                                                entry.quantity,
                                                                            ) /
                                                                                10000,
                                                                        )}
                                                                    </p>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                            <InputError
                                                id={`transfer-item-error-${index}`}
                                                role="alert"
                                                message={itemServerError}
                                            />
                                        </div>
                                    );
                                })}
                            </div>

                            {Object.keys(form.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {translate(
                                        locale,
                                        'forms.validation.summary',
                                    )}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        destinationBranches.length === 0 ||
                                        products.length === 0 ||
                                        sourceWarehouses.length === 0
                                    }
                                >
                                    {form.processing
                                        ? translate(
                                              locale,
                                              'branchTransferPage.submitting',
                                          )
                                        : translate(
                                              locale,
                                              'branchTransferPage.submitDraft',
                                          )}
                                </Button>
                            </div>
                        </form>
                    </BusinessTaskSection>
                )}

                <section
                    data-lenya-tour-target="workspace-list"
                    className="workspace-branch-transfers-list space-y-4"
                >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {translate(
                                    locale,
                                    'branchTransferPage.historyTitle',
                                    {
                                        total: formatNumber(transfers.total),
                                    },
                                )}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branchTransferPage.historyDescription',
                                )}
                            </p>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-[minmax(12rem,1fr)_12rem_auto]">
                            <Input
                                aria-label={translate(
                                    locale,
                                    'branchTransferPage.searchLabel',
                                )}
                                placeholder={translate(
                                    locale,
                                    'branchTransferPage.searchPlaceholder',
                                )}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                            <select
                                aria-label={translate(
                                    locale,
                                    'branchTransferPage.statusLabel',
                                )}
                                value={status}
                                onChange={(event) =>
                                    setStatus(
                                        event.target.value as Status | 'all',
                                    )
                                }
                                className="h-11 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="all">
                                    {translate(
                                        locale,
                                        'branchTransferPage.allStatuses',
                                    )}
                                </option>
                                {Object.entries(statusLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={applyFilters}
                            >
                                {translate(
                                    locale,
                                    'branchTransferPage.applyFilters',
                                )}
                            </Button>
                        </div>
                    </div>

                    {transfers.data.length === 0 ? (
                        <div className="workspace-branch-transfers-empty rounded-xl border border-dashed p-8 text-center">
                            <ClipboardList
                                aria-hidden="true"
                                className="mx-auto size-8 text-muted-foreground"
                            />
                            <p className="mt-3 font-medium">
                                {translate(
                                    locale,
                                    'branchTransferPage.emptyTitle',
                                )}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branchTransferPage.emptyDescription',
                                )}
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3">
                            {transfers.data.map((transfer) => (
                                <article
                                    key={transfer.id}
                                    className="space-y-4 rounded-xl border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">
                                                    {transfer.reference}
                                                </h3>
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                                                    {
                                                        statusLabels[
                                                            transfer.status
                                                        ]
                                                    }
                                                </span>
                                            </div>
                                            <p className="mt-2 text-sm">
                                                {transfer.source_branch_name}{' '}
                                                <ArrowLeftRight
                                                    aria-hidden="true"
                                                    className="mx-1 inline size-3.5"
                                                />{' '}
                                                {
                                                    transfer.destination_branch_name
                                                }
                                            </p>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {transfer.reason}
                                            </p>
                                            {transfer.notes && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {transfer.notes}
                                                </p>
                                            )}
                                        </div>
                                        <time
                                            className="shrink-0 text-xs text-muted-foreground"
                                            dateTime={transfer.created_at}
                                        >
                                            {formatDateTime(
                                                transfer.created_at,
                                            )}
                                        </time>
                                    </div>

                                    <div className="space-y-2 lg:hidden">
                                        {transfer.items.map((item, index) => (
                                            <dl
                                                key={
                                                    transfer.id +
                                                    '-mobile-' +
                                                    index
                                                }
                                                className="grid gap-3 rounded-lg border p-3 text-sm"
                                            >
                                                <div className="grid gap-1">
                                                    <dt className="text-xs font-medium text-muted-foreground">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableProduct',
                                                        )}
                                                    </dt>
                                                    <dd className="font-medium break-words">
                                                        {item.product_name}{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            ({item.sku})
                                                        </span>
                                                    </dd>
                                                    {item.traceability &&
                                                        item.traceability
                                                            .length > 0 && (
                                                            <dd className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                                                                {item.traceability.map(
                                                                    (
                                                                        entry,
                                                                        traceIndex,
                                                                    ) => (
                                                                        <span
                                                                            key={
                                                                                traceIndex
                                                                            }
                                                                            className="rounded bg-muted px-2 py-1"
                                                                        >
                                                                            {translate(
                                                                                locale,
                                                                                entry.kind ===
                                                                                    'serial'
                                                                                    ? 'branchTransferPage.scan.kind.serial'
                                                                                    : 'branchTransferPage.scan.kind.lot',
                                                                            )}
                                                                            :{' '}
                                                                            {
                                                                                entry.identifier
                                                                            }{' '}
                                                                            ×{' '}
                                                                            {
                                                                                entry.quantity
                                                                            }
                                                                        </span>
                                                                    ),
                                                                )}
                                                            </dd>
                                                        )}
                                                </div>
                                                <div className="grid grid-cols-2 gap-3">
                                                    <div className="min-w-0">
                                                        <dt className="text-xs font-medium text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'branchTransferPage.tableSource',
                                                            )}
                                                        </dt>
                                                        <dd className="mt-1 break-words">
                                                            {
                                                                item.source_warehouse_name
                                                            }
                                                        </dd>
                                                    </div>
                                                    <div className="min-w-0">
                                                        <dt className="text-xs font-medium text-muted-foreground">
                                                            {translate(
                                                                locale,
                                                                'branchTransferPage.tableDestination',
                                                            )}
                                                        </dt>
                                                        <dd className="mt-1 break-words">
                                                            {
                                                                item.destination_warehouse_name
                                                            }
                                                        </dd>
                                                    </div>
                                                </div>
                                                <div className="flex items-center justify-between gap-3 border-t pt-2">
                                                    <dt className="text-xs font-medium text-muted-foreground">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableQuantity',
                                                        )}
                                                    </dt>
                                                    <dd className="text-end font-semibold tabular-nums">
                                                        {item.quantity}
                                                    </dd>
                                                </div>
                                            </dl>
                                        ))}
                                    </div>
                                    <div className="hidden overflow-x-auto rounded-lg border lg:block">
                                        <table className="w-full min-w-[36rem] text-start text-sm">
                                            <thead className="bg-muted/50">
                                                <tr>
                                                    <th className="px-3 py-2 font-medium">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableProduct',
                                                        )}
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableSource',
                                                        )}
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableDestination',
                                                        )}
                                                    </th>
                                                    <th className="px-3 py-2 text-end font-medium">
                                                        {translate(
                                                            locale,
                                                            'branchTransferPage.tableQuantity',
                                                        )}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {transfer.items.map(
                                                    (item, index) => (
                                                        <tr
                                                            key={
                                                                transfer.id +
                                                                '-' +
                                                                index
                                                            }
                                                            className="border-t"
                                                        >
                                                            <td className="px-3 py-2">
                                                                {
                                                                    item.product_name
                                                                }{' '}
                                                                <span className="text-xs text-muted-foreground">
                                                                    ({item.sku})
                                                                </span>
                                                                {item.traceability &&
                                                                    item
                                                                        .traceability
                                                                        .length >
                                                                        0 && (
                                                                        <div className="mt-1 flex flex-wrap gap-1 text-xs text-muted-foreground">
                                                                            {item.traceability.map(
                                                                                (
                                                                                    entry,
                                                                                    traceIndex,
                                                                                ) => (
                                                                                    <span
                                                                                        key={
                                                                                            traceIndex
                                                                                        }
                                                                                        className="rounded bg-muted px-2 py-1"
                                                                                    >
                                                                                        {translate(
                                                                                            locale,
                                                                                            entry.kind ===
                                                                                                'serial'
                                                                                                ? 'branchTransferPage.scan.kind.serial'
                                                                                                : 'branchTransferPage.scan.kind.lot',
                                                                                        )}
                                                                                        :{' '}
                                                                                        {
                                                                                            entry.identifier
                                                                                        }{' '}
                                                                                        ×{' '}
                                                                                        {
                                                                                            entry.quantity
                                                                                        }
                                                                                    </span>
                                                                                ),
                                                                            )}
                                                                        </div>
                                                                    )}
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                {
                                                                    item.source_warehouse_name
                                                                }
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                {
                                                                    item.destination_warehouse_name
                                                                }
                                                            </td>
                                                            <td className="px-3 py-2 text-end tabular-nums">
                                                                {item.quantity}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    {actionButtons(transfer)}
                                </article>
                            ))}
                        </div>
                    )}

                    {transfers.last_page > 1 && (
                        <div className="flex items-center justify-between border-t pt-4">
                            <p className="text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'branchTransferPage.pagination',
                                    {
                                        current: formatNumber(
                                            transfers.current_page,
                                        ),
                                        last: formatNumber(transfers.last_page),
                                    },
                                )}
                            </p>
                            <div className="flex gap-2">
                                {transfers.prev_page_url && (
                                    <Link
                                        href={transfers.prev_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        {translate(
                                            locale,
                                            'branchTransferPage.previous',
                                        )}
                                    </Link>
                                )}
                                {transfers.next_page_url && (
                                    <Link
                                        href={transfers.next_page_url}
                                        preserveScroll
                                        className="rounded-md border px-3 py-2 text-sm"
                                    >
                                        {translate(
                                            locale,
                                            'branchTransferPage.next',
                                        )}
                                    </Link>
                                )}
                            </div>
                        </div>
                    )}
                </section>
            </div>
            <UniversalScannerDialog
                open={scannerOpen}
                onOpenChange={setScannerOpen}
                workspaceId={branch.workspace_id}
                title={translate(locale, 'branchTransferPage.scan.title')}
                entityLabel={translate(
                    locale,
                    'branchTransferPage.scan.entityLabel',
                )}
                duplicatePolicy="increment"
                quantityEnabled
                onApply={applyScannedTransferItems}
            />
        </>
    );
}
