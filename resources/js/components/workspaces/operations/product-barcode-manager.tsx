import { useEffect, useState } from 'react';

import {
    hasGs1SupplementalMetadata,
    parseGs1ElementString,
    prepareGs1ResolverValue,
} from '@/lib/universal-scanner-core.mjs';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import UniversalScannerDialog, {
    type ScanQueueItem,
} from '@/components/workspaces/operations/universal-scanner-dialog';

type BarcodeRow = {
    id: number | null;
    value: string;
    format: string | null;
    is_primary: boolean;
    status: string;
    created_at: string | null;
    is_legacy?: boolean;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    workspaceId: number;
    productId: number;
    productName: string;
    canManage: boolean;
};

const request = async (
    url: string,
    method: 'GET' | 'POST' | 'DELETE',
    body?: Record<string, unknown>,
): Promise<Record<string, unknown>> => {
    const csrfToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const payload = (await response.json().catch(() => ({}))) as Record<
        string,
        unknown
    >;
    if (!response.ok) {
        const errors =
            payload.errors && typeof payload.errors === 'object'
                ? Object.values(payload.errors as Record<string, unknown>)
                      .flatMap((value) =>
                          Array.isArray(value) ? value : [value],
                      )
                      .filter(
                          (value): value is string => typeof value === 'string',
                      )
                      .join(' · ')
                : '';
        throw new Error(
            typeof payload.message === 'string'
                ? payload.message
                : errors || 'عملیات بارکد انجام نشد.',
        );
    }
    return payload;
};

const idempotencyKey = (): string =>
    globalThis.crypto?.randomUUID?.() ??
    'barcode-' + Date.now() + '-' + Math.random().toString(36).slice(2);

type PreparedProductBarcode = {
    value: string;
    redactedInternalAis: boolean;
};

const prepareProductBarcode = (
    barcodeValue: string,
    barcodeFormat: string | null,
): PreparedProductBarcode => {
    const normalized = barcodeValue.trim();
    if (!normalized) throw new Error('مقدار بارکد خالی است.');

    const prepared = prepareGs1ResolverValue(normalized, barcodeFormat);
    if (
        prepared.isGs1 &&
        prepared.resolverValue !== null &&
        !/^\d{14}$/u.test(prepared.resolverValue) &&
        hasGs1SupplementalMetadata(
            parseGs1ElementString(prepared.resolverValue),
        )
    ) {
        throw new Error(
            'این شناسه شامل بچ، سریال، تاریخ یا ویژگی تکمیلی GS1 است و نمی‌تواند بارکد ثابت محصول باشد؛ فقط GTIN خالص را ثبت کنید.',
        );
    }

    if (prepared.isGs1 && prepared.internalAis.length > 0) {
        if (prepared.resolverValue === null) {
            throw new Error(
                'شناسه فقط شامل فیلدهای داخلی GS1 است و در کاتالوگ کالا ذخیره نمی‌شود.',
            );
        }

        return {
            value: prepared.resolverValue,
            redactedInternalAis: true,
        };
    }

    return {
        value: normalized,
        redactedInternalAis: false,
    };
};

export default function ProductBarcodeManager({
    open,
    onOpenChange,
    workspaceId,
    productId,
    productName,
    canManage,
}: Props) {
    const [barcodes, setBarcodes] = useState<BarcodeRow[]>([]);
    const [value, setValue] = useState('');
    const [format, setFormat] = useState('');
    const [makePrimary, setMakePrimary] = useState(false);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState(false);
    const [scannerOpen, setScannerOpen] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    const endpoint =
        '/workspaces/' +
        workspaceId +
        '/operations/catalog/products/' +
        productId +
        '/barcodes';

    const refresh = async (): Promise<boolean> => {
        setLoading(true);
        setError('');
        try {
            const payload = await request(endpoint, 'GET');
            setBarcodes(
                Array.isArray(payload.barcodes)
                    ? (payload.barcodes as BarcodeRow[])
                    : [],
            );
            return true;
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'خواندن بارکدها ناموفق بود.',
            );
            return false;
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        let active = true;
        if (open) {
            setLoading(true);
            setError('');
            request(endpoint, 'GET')
                .then((payload) => {
                    if (active) {
                        setBarcodes(
                            Array.isArray(payload.barcodes)
                                ? (payload.barcodes as BarcodeRow[])
                                : [],
                        );
                    }
                })
                .catch((reason: unknown) => {
                    if (active)
                        setError(
                            reason instanceof Error
                                ? reason.message
                                : 'خواندن بارکدها ناموفق بود.',
                        );
                })
                .finally(() => {
                    if (active) setLoading(false);
                });
        }
        return () => {
            active = false;
        };
    }, [open, endpoint]);

    const addBarcode = async (
        barcodeValue: string,
        barcodeFormat: string | null,
        primary = false,
    ) => {
        if (!barcodeValue.trim() || !canManage || busy) return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            const prepared = prepareProductBarcode(barcodeValue, barcodeFormat);

            await request(endpoint, 'POST', {
                value: prepared.value,
                format: barcodeFormat || null,
                is_primary: primary,
                idempotency_key: idempotencyKey(),
            });
            const refreshed = await refresh();
            setValue('');
            setFormat('');
            setMakePrimary(false);
            const successMessage = primary
                ? 'بارکد اصلی تغییر کرد.'
                : 'شناسه به کاتالوگ کالا افزوده شد.';
            const privacyNotice = prepared.redactedInternalAis
                ? ' فیلدهای داخلی ۹۰ تا ۹۹ برای ثبت سمت سرور حذف شدند.'
                : '';
            if (refreshed) {
                setNotice(successMessage + privacyNotice);
            } else {
                setNotice(
                    'ثبت در سرور انجام شد، اما دریافت دوباره فهرست شناسه‌ها ناموفق بود.' +
                        privacyNotice,
                );
            }
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'ثبت بارکد ناموفق بود.',
            );
        } finally {
            setBusy(false);
        }
    };

    const removeBarcode = async (barcodeId: number) => {
        if (
            !canManage ||
            busy ||
            !window.confirm('این شناسه غیرفعال شود؟ سابقه آن حذف نخواهد شد.')
        )
            return;
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await request(endpoint + '/' + barcodeId, 'DELETE', {
                idempotency_key: idempotencyKey(),
            });
            const refreshed = await refresh();
            setNotice(
                refreshed
                    ? 'شناسه غیرفعال شد و تاریخچه آن حفظ شد.'
                    : 'غیرفعال‌سازی در سرور انجام شد، اما دریافت دوباره فهرست ناموفق بود.',
            );
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : 'غیرفعال‌سازی بارکد ناموفق بود.',
            );
        } finally {
            setBusy(false);
        }
    };

    const addScanned = async (items: ScanQueueItem[]) => {
        if (!canManage || busy) return;

        const unique = new Map<
            string,
            { value: string; format: string | null }
        >();
        for (const item of items) {
            if (
                item.status === 'matched' &&
                item.productId !== String(productId)
            )
                continue;
            if (item.status === 'error') continue;
            const codes = item.scannedCodes?.length
                ? item.scannedCodes
                : (item.scannedValues?.length
                      ? item.scannedValues
                      : [item.lastBarcode || item.barcode]
                  ).map((scannedValue) => ({
                      value: scannedValue,
                      format: item.format,
                  }));
            for (const scannedCode of codes) {
                if (!unique.has(scannedCode.value)) {
                    unique.set(scannedCode.value, {
                        value: scannedCode.value,
                        format: scannedCode.format,
                    });
                }
            }
        }

        if (unique.size === 0) {
            setError('شناسه قابل ثبت برای این کالا در صف اسکن پیدا نشد.');
            setScannerOpen(false);
            return;
        }

        setBusy(true);
        setError('');
        setNotice('');
        const failures: string[] = [];
        let succeeded = 0;
        let redactedCount = 0;
        let refreshFailed = false;

        try {
            for (const scanned of unique.values()) {
                try {
                    const prepared = prepareProductBarcode(
                        scanned.value,
                        scanned.format,
                    );
                    await request(endpoint, 'POST', {
                        value: prepared.value,
                        format: scanned.format || null,
                        is_primary: false,
                        idempotency_key: idempotencyKey(),
                    });
                    succeeded++;
                    if (prepared.redactedInternalAis) redactedCount++;
                } catch (reason) {
                    failures.push(
                        reason instanceof Error
                            ? reason.message
                            : 'ثبت یک شناسه ناموفق بود.',
                    );
                }
            }

            setLoading(true);
            try {
                const payload = await request(endpoint, 'GET');
                setBarcodes(
                    Array.isArray(payload.barcodes)
                        ? (payload.barcodes as BarcodeRow[])
                        : [],
                );
            } catch {
                refreshFailed = true;
            } finally {
                setLoading(false);
            }

            if (succeeded > 0) {
                setNotice(
                    succeeded.toLocaleString('fa-IR') +
                        ' شناسه ثبت شد.' +
                        (redactedCount > 0
                            ? ' فیلدهای داخلی ۹۰ تا ۹۹ برای ثبت سمت سرور حذف شدند.'
                            : ''),
                );
            }

            const distinctFailures = [...new Set(failures)];
            const failureSummary = distinctFailures.slice(0, 3).join(' · ');
            const failureOverflow =
                distinctFailures.length > 3
                    ? ' · موارد دیگر نیز ناموفق بود.'
                    : '';
            const messages: string[] = [];
            if (failures.length > 0) {
                messages.push(
                    failures.length.toLocaleString('fa-IR') +
                        ' شناسه ثبت نشد: ' +
                        failureSummary +
                        failureOverflow,
                );
            }
            if (refreshFailed) {
                messages.push(
                    'ثبت‌ها انجام شد، اما دریافت دوباره فهرست شناسه‌ها ناموفق بود.',
                );
            }
            if (messages.length > 0) setError(messages.join(' '));
        } finally {
            setBusy(false);
            setScannerOpen(false);
        }
    };

    return (
        <>
            <Dialog open={open} onOpenChange={onOpenChange}>
                <DialogContent className="max-h-[85vh] max-w-2xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>شناسه‌های کالا</DialogTitle>
                        <DialogDescription>
                            {productName} · بارکد اصلی و شناسه‌های جایگزین را
                            مدیریت کنید. غیرفعال‌سازی تاریخچه را حذف نمی‌کند.
                        </DialogDescription>
                    </DialogHeader>

                    {error ? (
                        <p
                            role="alert"
                            className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ) : null}
                    {notice ? (
                        <p
                            role="status"
                            className="rounded-lg border p-3 text-sm"
                        >
                            {notice}
                        </p>
                    ) : null}

                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="text-sm font-semibold">
                                بارکدهای ثبت‌شده
                            </h3>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => void refresh()}
                            >
                                تازه‌سازی
                            </Button>
                        </div>
                        {loading ? (
                            <p className="text-sm text-muted-foreground">
                                در حال دریافت شناسه‌ها...
                            </p>
                        ) : barcodes.length ? (
                            <div className="space-y-2">
                                {barcodes.map((barcode, index) => (
                                    <div
                                        key={barcode.id ?? 'legacy-' + index}
                                        className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p
                                                className="font-mono text-sm"
                                                dir="ltr"
                                            >
                                                {barcode.value}
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                <Badge
                                                    variant={
                                                        barcode.status ===
                                                        'active'
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {barcode.status === 'active'
                                                        ? 'فعال'
                                                        : 'غیرفعال'}
                                                </Badge>
                                                {barcode.is_primary ? (
                                                    <Badge>اصلی</Badge>
                                                ) : null}
                                                {barcode.is_legacy ? (
                                                    <Badge variant="outline">
                                                        سازگاری قدیمی
                                                    </Badge>
                                                ) : null}
                                                <span className="text-xs text-muted-foreground">
                                                    {barcode.format ??
                                                        'نوع نامشخص'}
                                                </span>
                                            </div>
                                        </div>
                                        {canManage ? (
                                            <div className="flex flex-wrap gap-2">
                                                {barcode.status === 'active' &&
                                                !barcode.is_primary ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            void addBarcode(
                                                                barcode.value,
                                                                barcode.format,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        اصلی‌کردن
                                                    </Button>
                                                ) : null}
                                                {barcode.id !== null &&
                                                barcode.status === 'active' ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            void removeBarcode(
                                                                barcode.id as number,
                                                            )
                                                        }
                                                    >
                                                        غیرفعال‌سازی
                                                    </Button>
                                                ) : null}
                                            </div>
                                        ) : null}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="rounded-lg border border-dashed p-5 text-center text-sm text-muted-foreground">
                                هنوز شناسه‌ای برای این کالا ثبت نشده است.
                            </p>
                        )}
                    </div>

                    {canManage ? (
                        <form
                            className="space-y-3 rounded-xl border p-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                void addBarcode(
                                    value,
                                    format || null,
                                    makePrimary,
                                );
                            }}
                        >
                            <h3 className="text-sm font-semibold">
                                افزودن شناسه جدید
                            </h3>
                            <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_180px]">
                                <label className="grid gap-1 text-sm">
                                    <span>مقدار بارکد / شناسه</span>
                                    <Input
                                        value={value}
                                        onChange={(event) =>
                                            setValue(event.target.value)
                                        }
                                        dir="ltr"
                                        required
                                        maxLength={512}
                                        className="text-left font-mono"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    <span>نوع شناسه</span>
                                    <select
                                        value={format}
                                        onChange={(event) =>
                                            setFormat(event.target.value)
                                        }
                                        className="h-11 rounded-md border border-input bg-background px-3 text-sm"
                                    >
                                        <option value="">
                                            تشخیص خودکار / نامشخص
                                        </option>
                                        <option value="EAN-13">EAN-13</option>
                                        <option value="EAN-8">EAN-8</option>
                                        <option value="UPC-A">UPC-A</option>
                                        <option value="UPC-E">UPC-E</option>
                                        <option value="Code 128">
                                            Code 128
                                        </option>
                                        <option value="Code 39">Code 39</option>
                                        <option value="Code 93">Code 93</option>
                                        <option value="ITF">ITF</option>
                                        <option value="ITF-14">ITF-14</option>
                                        <option value="GS1-128">GS1-128</option>
                                        <option value="GS1">GS1</option>
                                        <option value="QR Code">QR Code</option>
                                        <option value="Micro QR Code">
                                            Micro QR Code
                                        </option>
                                        <option value="GS1 QR Code">
                                            GS1 QR Code
                                        </option>
                                        <option value="Data Matrix">
                                            Data Matrix
                                        </option>
                                        <option value="GS1 DataMatrix">
                                            GS1 DataMatrix
                                        </option>
                                        <option value="PDF417">PDF417</option>
                                        <option value="Aztec">Aztec</option>
                                        <option value="GS1 DataBar">
                                            GS1 DataBar
                                        </option>
                                        <option value="GS1 DataBar Expanded">
                                            GS1 DataBar Expanded
                                        </option>
                                        <option value="GS1 DataBar Limited">
                                            GS1 DataBar Limited
                                        </option>
                                    </select>
                                </label>
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={makePrimary}
                                    onChange={(event) =>
                                        setMakePrimary(event.target.checked)
                                    }
                                />
                                این شناسه بارکد اصلی کالا باشد
                            </label>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={busy || !value.trim()}
                                >
                                    ثبت شناسه
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() => setScannerOpen(true)}
                                >
                                    اسکن چند شناسه
                                </Button>
                            </div>
                        </form>
                    ) : null}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            بستن
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <UniversalScannerDialog
                open={scannerOpen}
                onOpenChange={setScannerOpen}
                workspaceId={workspaceId}
                title="ثبت چند شناسه برای کالا"
                onApply={(items) => void addScanned(items)}
            />
        </>
    );
}
