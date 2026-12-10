import { Head, router, usePage } from '@inertiajs/react';
import type { FormDataConvertible } from '@inertiajs/core';
import { useEffect, useState, type FormEvent } from 'react';
import { Layers3, Plus, Search, Tag, Warehouse } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatPersianDateTime } from '@/lib/persian-calendar';
import { Input } from '@/components/ui/input';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Product = {
    id: number;
    parent_product_id: number | null;
    category_id: number | null;
    sku: string;
    barcode: string | null;
    name: string;
    type: string;
    unit: string;
    attributes: Record<string, unknown> | string | null;
    track_inventory: boolean;
    status: string;
    revision: number;
};
type Branch = { id: number; name: string };
type Balance = {
    id: number;
    productId: number;
    warehouseId: number;
    branchId: number | null;
    productName: string;
    sku: string;
    barcode: string | null;
    warehouseName: string;
    quantity: string;
    reservedQuantity: string;
    availableQuantity: string;
};
type PriceItemEvent = {
    revision: number;
    eventKey: string;
    currency: string;
    actorName: string | null;
    occurredAt: string;
    fromUnitPrice?: string | null;
    toUnitPrice?: string;
};
type PriceList = {
    id: number;
    branchId: number | null;
    code: string;
    name: string;
    currency: string;
    validFrom: string | null;
    validUntil: string | null;
    status: string;
    items: {
        productId: number;
        revision: number;
        unitPrice?: string;
        events: PriceItemEvent[];
    }[];
};
type ReservationEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    eventKey: string;
    requestKey: string | null;
    actorName: string | null;
    occurredAt: string;
};
type StockReservation = {
    id: number;
    productId: number;
    productName: string;
    sku: string;
    warehouseId: number;
    quantity: string;
    status: string;
    createdAt: string;
    releasedAt: string | null;
    consumedAt: string | null;
    events: ReservationEvent[];
};
type SalesOrder = {
    id: number;
    number: string;
    status: string;
    totalAmount: string | null;
    currency: string;
    createdAt: string;
    warehouseId: number;
    warehouseName: string;
    branchId: number | null;
    customerName: string | null;
    canManageStock: boolean;
    reservations: StockReservation[];
};
type CatalogDetailEvent = {
    id: number;
    eventKey: string;
    fromRevision: number | null;
    toRevision: number;
    metadata: Record<string, unknown>;
    actorName: string | null;
    occurredAt: string;
};
type CatalogDetailVariant = {
    id: number;
    parentProductId: number | null;
    categoryId: number | null;
    sku: string;
    barcode: string | null;
    name: string;
    type: string;
    unit: string;
    attributes: Record<string, unknown>;
    tracksInventory: boolean;
    status: string;
    revision: number;
    events: CatalogDetailEvent[];
};
type CatalogDetail = {
    canViewFinancials: boolean;
    productId: number;
    product: CatalogDetailVariant;
    parent: CatalogDetailVariant;
    variants: CatalogDetailVariant[];
    balances: {
        productId: number;
        warehouseId: number;
        branchId: number | null;
        warehouseName: string;
        quantity: string;
        reservedQuantity: string;
        availableQuantity: string;
    }[];
    movements: {
        id: number;
        productId: number;
        warehouseId: number;
        branchId: number | null;
        warehouseName: string;
        type: string;
        quantity: string;
        referenceType: string | null;
        referenceId: number | null;
        createdAt: string;
    }[];
    priceLists: {
        productId: number;
        priceListId: number;
        priceListCode: string;
        priceListName: string;
        currency: string;
        branchId: number | null;
        validFrom: string | null;
        validUntil: string | null;
        revision: number;
        unitPrice?: string;
        events: PriceItemEvent[];
    }[];
};
type ProductsPagination = {
    currentPage: number;
    perPage: number;
    lastPage: number;
    total: number;
    from: number | null;
    to: number | null;
    hasMorePages: boolean;
};
type CatalogFilters = {
    q: string;
    status: string;
    type: string;
    category_id: number | null;
    branch_id: number | null;
    sort: string;
    page: number;
    per_page: number;
};
type Props = {
    workspace: { id: number; name: string };
    canViewFinancials?: boolean;
    canManageCatalog: boolean;
    canManagePriceLists: boolean;
    manageableBranchIds?: number[];
    branches: Branch[];
    products: Product[];
    productsPagination: ProductsPagination;
    filters: CatalogFilters;
    balances: Balance[];
    priceLists: PriceList[];
    salesOrders: SalesOrder[];
    barcodeUniqueness: string;
    errors?: Record<string, string>;
};

const priceEventLabel: Record<string, string> = {
    baseline: 'ثبت اولیه',
    price_created: 'ثبت قیمت',
    price_updated: 'تغییر قیمت',
    price_confirmed: 'تأیید قیمت بدون تغییر',
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'catalog-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);

export default function StoreVariants() {
    const props = usePage().props as unknown as Props;
    const base = '/workspaces/' + props.workspace.id + '/store-catalog';
    const [query, setQuery] = useState(props.filters.q);
    const [statusFilter, setStatusFilter] = useState(props.filters.status);
    const [typeFilter, setTypeFilter] = useState(props.filters.type);
    const [branchFilter, setBranchFilter] = useState(
        props.filters.branch_id === null ? '' : String(props.filters.branch_id),
    );
    const [sortFilter, setSortFilter] = useState(props.filters.sort);
    const [perPage, setPerPage] = useState(String(props.filters.per_page));
    const [filtering, setFiltering] = useState(false);
    const [parentId, setParentId] = useState('');
    const [variantName, setVariantName] = useState('');
    const [variantSku, setVariantSku] = useState('');
    const [variantBarcode, setVariantBarcode] = useState('');
    const [attributeRows, setAttributeRows] = useState([
        { key: '', value: '' },
    ]);
    const [editingProduct, setEditingProduct] = useState<Product | null>(null);
    const [editName, setEditName] = useState('');
    const [editSku, setEditSku] = useState('');
    const [editBarcode, setEditBarcode] = useState('');
    const [editUnit, setEditUnit] = useState('');
    const [editAttributeRows, setEditAttributeRows] = useState([
        { key: '', value: '' },
    ]);
    const [detailProductId, setDetailProductId] = useState<number | null>(null);
    const [productDetail, setProductDetail] = useState<CatalogDetail | null>(
        null,
    );
    const [detailLoading, setDetailLoading] = useState(false);
    const [priceListCode, setPriceListCode] = useState('');
    const [priceListName, setPriceListName] = useState('');
    const [priceCurrency, setPriceCurrency] = useState('');
    const [priceBranch, setPriceBranch] = useState('');
    const [validFrom, setValidFrom] = useState('');
    const [validUntil, setValidUntil] = useState('');
    const [selectedList, setSelectedList] = useState('');
    const [selectedProduct, setSelectedProduct] = useState('');
    const [unitPrice, setUnitPrice] = useState('');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        setQuery(props.filters.q);
        setStatusFilter(props.filters.status);
        setTypeFilter(props.filters.type);
        setBranchFilter(
            props.filters.branch_id === null
                ? ''
                : String(props.filters.branch_id),
        );
        setSortFilter(props.filters.sort);
        setPerPage(String(props.filters.per_page));
    }, [props.filters]);

    const parents = props.products.filter(
        (product) =>
            product.parent_product_id === null && product.status === 'active',
    );
    const variants = props.products.filter(
        (product) => product.parent_product_id !== null,
    );
    const visibleBaseProducts = props.products.filter(
        (product) => product.parent_product_id === null,
    );

    function applyCatalogFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (filtering) return;

        setFiltering(true);
        router.get(
            base,
            {
                q: query.trim() || null,
                status: statusFilter || null,
                type: typeFilter || null,
                branch_id: branchFilter ? Number(branchFilter) : null,
                sort: sortFilter,
                page: 1,
                per_page: Number(perPage),
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: [
                    'products',
                    'productsPagination',
                    'filters',
                    'branches',
                    'warehouses',
                    'balances',
                    'salesOrders',
                    'priceLists',
                ],
                onError: () =>
                    setNotice(
                        'فیلترهای کاتالوگ اعمال نشد؛ مقادیر انتخاب‌شده را بررسی کنید.',
                    ),
                onFinish: () => setFiltering(false),
            },
        );
    }

    function resetCatalogFilters() {
        if (filtering) return;
        setQuery('');
        setStatusFilter('');
        setTypeFilter('');
        setBranchFilter('');
        setSortFilter('name');
        setPerPage('50');
        setFiltering(true);
        router.get(
            base,
            {
                q: null,
                status: null,
                type: null,
                category_id: null,
                branch_id: null,
                sort: 'name',
                page: 1,
                per_page: 50,
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: [
                    'products',
                    'productsPagination',
                    'filters',
                    'branches',
                    'warehouses',
                    'balances',
                    'salesOrders',
                    'priceLists',
                ],
                onError: () =>
                    setNotice('پاک‌کردن جست‌وجو و فیلترهای کاتالوگ انجام نشد.'),
                onFinish: () => setFiltering(false),
            },
        );
    }

    function visitCatalogPage(page: number) {
        if (filtering || page < 1 || page > props.productsPagination.lastPage) {
            return;
        }

        setFiltering(true);
        router.get(
            base,
            {
                ...props.filters,
                page,
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: [
                    'products',
                    'productsPagination',
                    'filters',
                    'branches',
                    'warehouses',
                    'balances',
                    'salesOrders',
                    'priceLists',
                ],
                onError: () => setNotice('بارگذاری صفحه کاتالوگ انجام نشد.'),
                onFinish: () => setFiltering(false),
            },
        );
    }
    const manageableBranchIds = Array.isArray(props.manageableBranchIds)
        ? props.manageableBranchIds
        : [];
    const editablePriceLists = props.priceLists.filter(
        (list) =>
            props.canManageCatalog ||
            (props.canManagePriceLists &&
                list.branchId !== null &&
                manageableBranchIds.includes(list.branchId)),
    );
    const editableBranches = props.branches.filter(
        (branch) =>
            props.canManageCatalog || manageableBranchIds.includes(branch.id),
    );
    const stockByProduct = new Map<number, Balance[]>();
    props.balances.forEach((balance) =>
        stockByProduct.set(balance.productId, [
            ...(stockByProduct.get(balance.productId) ?? []),
            balance,
        ]),
    );
    const catalogDetailEntities = productDetail
        ? [
              productDetail.parent,
              productDetail.product,
              ...productDetail.variants,
          ].filter(
              (product, index, all) =>
                  all.findIndex((candidate) => candidate.id === product.id) ===
                  index,
          )
        : [];
    const catalogDetailEvents = catalogDetailEntities
        .flatMap((product) =>
            product.events.map((event) => ({
                ...event,
                productName: product.name,
                productId: product.id,
            })),
        )
        .sort(
            (left, right) =>
                new Date(right.occurredAt).getTime() -
                new Date(left.occurredAt).getTime(),
        );

    async function showProductDetail(product: Product) {
        setDetailProductId(product.id);
        setProductDetail(null);
        setDetailLoading(true);

        try {
            const response = await fetch(base + '/products/' + product.id, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = (await response.json()) as CatalogDetail & {
                message?: string;
            };
            if (!response.ok) {
                throw new Error(payload.message ?? 'جزئیات کالا دریافت نشد.');
            }
            setProductDetail(payload);
        } catch (error) {
            setNotice(
                error instanceof Error
                    ? error.message
                    : 'دریافت جزئیات کالا انجام نشد.',
            );
            setDetailProductId(null);
        } finally {
            setDetailLoading(false);
        }
    }

    function closeProductDetail() {
        setDetailProductId(null);
        setProductDetail(null);
    }

    function beginEditProduct(product: Product) {
        if (!props.canManageCatalog || busy) return;
        const decoded = (() => {
            try {
                const value =
                    typeof product.attributes === 'string'
                        ? JSON.parse(product.attributes)
                        : product.attributes;
                return value &&
                    typeof value === 'object' &&
                    !Array.isArray(value)
                    ? (value as Record<string, unknown>)
                    : {};
            } catch {
                return {};
            }
        })();

        const parent =
            product.parent_product_id === null
                ? null
                : props.products.find(
                      (item) => item.id === product.parent_product_id,
                  );
        const variantLabel =
            parent && product.name.startsWith(parent.name + ' — ')
                ? product.name.slice(parent.name.length + 3)
                : product.name;

        setEditingProduct(product);
        setEditName(
            product.parent_product_id === null ? product.name : variantLabel,
        );
        setEditSku(product.sku);
        setEditBarcode(product.barcode ?? '');
        setEditUnit(product.unit);
        const rows = Object.entries(decoded).map(([key, value]) => ({
            key,
            value: String(value),
        }));
        setEditAttributeRows(rows.length ? rows : [{ key: '', value: '' }]);
    }

    function cancelEditProduct() {
        setEditingProduct(null);
        setEditName('');
        setEditSku('');
        setEditBarcode('');
        setEditUnit('');
        setEditAttributeRows([{ key: '', value: '' }]);
    }

    function saveProductEdit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManageCatalog || !editingProduct || busy) return;

        const attributes: Record<string, string> = {};
        for (const row of editAttributeRows) {
            const key = row.key.trim();
            const value = row.value.trim();
            if (!key && !value) continue;
            if (!key || !value || key.length > 60 || value.length > 100) {
                setNotice('هر ویژگی باید نام و مقدار معتبر داشته باشد.');
                return;
            }
            attributes[key] = value;
        }
        if (Object.keys(attributes).length > 20) {
            setNotice('حداکثر ۲۰ ویژگی برای هر کالا قابل ثبت است.');
            return;
        }
        if (
            !editName.trim() ||
            !editSku.trim() ||
            (editingProduct.parent_product_id === null && !editUnit.trim())
        ) {
            setNotice('نام، SKU و واحد اندازه‌گیری کالای پایه الزامی است.');
            return;
        }

        const isBaseProduct = editingProduct.parent_product_id === null;
        const payload: Record<string, FormDataConvertible> = {
            expected_revision: editingProduct.revision,
            name: editName.trim(),
            sku: editSku.trim(),
            barcode: editBarcode.trim() || null,
            attributes,
            idempotency_key: requestKey(),
            ...(isBaseProduct
                ? {
                      unit: editUnit.trim(),
                      category_id: editingProduct.category_id ?? null,
                  }
                : {}),
        };

        setBusy(true);
        router.put(
            base +
                (isBaseProduct ? '/products/' : '/variants/') +
                editingProduct.id,
            payload,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        isBaseProduct
                            ? 'کالای پایه و نام‌گذاری تنوع‌های وابسته به‌روزرسانی شد.'
                            : 'تنوع کالا به‌روزرسانی شد.',
                    );
                    cancelEditProduct();
                },
                onError: () =>
                    setNotice(
                        'ویرایش انجام نشد؛ احتمال تکرار SKU/بارکد یا تغییر هم‌زمان نسخه کالا وجود دارد.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function submitVariant(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !props.canManageCatalog ||
            busy ||
            !parentId ||
            !variantName.trim() ||
            !variantSku.trim()
        )
            return;
        const attributes = Object.fromEntries(
            attributeRows
                .filter((row) => row.key.trim() && row.value.trim())
                .map((row) => [row.key.trim(), row.value.trim()]),
        );
        setBusy(true);
        router.post(
            base + '/products/' + parentId + '/variants',
            {
                name: variantName.trim(),
                sku: variantSku.trim(),
                barcode: variantBarcode.trim() || null,
                attributes,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('تنوع کالا در کاتالوگ ثبت شد.');
                    setVariantName('');
                    setVariantSku('');
                    setVariantBarcode('');
                    setAttributeRows([{ key: '', value: '' }]);
                },
                onError: () =>
                    setNotice(
                        'ثبت تنوع انجام نشد؛ خطاهای اعتبارسنجی را بررسی کنید.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function submitPriceList(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy || !priceListCode.trim() || !priceListName.trim()) return;
        if (
            !props.canManageCatalog &&
            (!props.canManagePriceLists ||
                !priceBranch ||
                !manageableBranchIds.includes(Number(priceBranch)))
        ) {
            setNotice(
                'مدیر شعبه باید قیمت‌نامه را به یکی از شعب مجاز خود متصل کند.',
            );
            return;
        }
        setBusy(true);
        router.post(
            base + '/price-lists',
            {
                code: priceListCode.trim(),
                name: priceListName.trim(),
                currency: priceCurrency.trim().toUpperCase(),
                branch_id: priceBranch ? Number(priceBranch) : null,
                valid_from: validFrom || null,
                valid_until: validUntil || null,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('فهرست قیمت ثبت شد.');
                    setPriceListCode('');
                    setPriceListName('');
                    setPriceCurrency('');
                    setPriceBranch('');
                    setValidFrom('');
                    setValidUntil('');
                },
                onError: () =>
                    setNotice(
                        'ثبت فهرست قیمت انجام نشد؛ کد، ارز و بازه اعتبار را بررسی کنید.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function savePrice(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const list = props.priceLists.find(
            (item) => item.id === Number(selectedList),
        );
        const canEdit = Boolean(
            list &&
            (props.canManageCatalog ||
                (props.canManagePriceLists &&
                    list.branchId !== null &&
                    manageableBranchIds.includes(list.branchId))),
        );
        if (!canEdit || busy || !selectedList || !selectedProduct || !unitPrice)
            return;
        const currentItem = list?.items.find(
            (item) => item.productId === Number(selectedProduct),
        );
        setBusy(true);
        router.put(
            base +
                '/price-lists/' +
                selectedList +
                '/products/' +
                selectedProduct,
            {
                unit_price: unitPrice,
                expected_revision: currentItem?.revision ?? 0,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('قیمت کالا در فهرست انتخابی ذخیره شد.');
                    setUnitPrice('');
                },
                onError: () =>
                    setNotice(
                        'ذخیره قیمت انجام نشد؛ محصول و فهرست قیمت را بررسی کنید.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    function toggleVariant(product: Product) {
        if (!props.canManageCatalog || busy) return;
        setBusy(true);
        router.patch(
            base + '/variants/' + product.id + '/status',
            {
                expected_revision: product.revision,
                status: product.status === 'active' ? 'inactive' : 'active',
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => setNotice('وضعیت تنوع کالا به‌روزرسانی شد.'),
                onError: () =>
                    setNotice(
                        'وضعیت تغییر نکرد؛ ممکن است نسخه کالا توسط کاربر دیگری تغییر کرده باشد.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    async function changeStockReservation(
        order: SalesOrder,
        action: 'reserve' | 'release',
    ) {
        if (!order.canManageStock || busy) return;
        setBusy(true);
        try {
            const csrf = document.querySelector<HTMLMetaElement>(
                'meta[name="csrf-token"]',
            )?.content;
            const response = await fetch(
                base +
                    '/sales/' +
                    order.id +
                    '/stock-reservations' +
                    (action === 'release' ? '/release' : ''),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                    },
                    body: JSON.stringify({ idempotency_key: requestKey() }),
                },
            );
            const payload = (await response.json().catch(() => ({}))) as {
                message?: string;
            };
            if (!response.ok)
                throw new Error(
                    payload.message ?? 'تغییر رزرو موجودی انجام نشد.',
                );
            setNotice(
                action === 'reserve'
                    ? 'رزرو موجودی سفارش ثبت شد.'
                    : 'رزروهای آزادشدنی سفارش آزاد شدند.',
            );
            router.reload({ only: ['salesOrders', 'balances', 'products'] });
        } catch (error) {
            setNotice(
                error instanceof Error
                    ? error.message
                    : 'ارتباط با سرویس رزرو موجودی برقرار نشد.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <Head title="تنوع و قیمت‌گذاری کالا | لنیا" />
            <main dir="rtl" className="mx-auto max-w-7xl space-y-6 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">
                            تنوع و قیمت‌گذاری کالا
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {props.workspace.name} · داده‌های واقعی کاتالوگ،
                            انبار و فهرست قیمت
                        </p>
                    </div>
                    <Badge variant="outline">
                        {props.canManageCatalog
                            ? 'مدیریت کاتالوگ و قیمت‌نامه'
                            : props.canManagePriceLists
                              ? 'مدیریت قیمت‌نامه شعبه'
                              : 'فقط مشاهده'}
                    </Badge>
                </header>

                {notice && (
                    <p
                        role="status"
                        className="rounded-lg border bg-muted/30 p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}
                {Object.values(props.errors ?? {}).some(Boolean) && (
                    <div
                        role="alert"
                        aria-live="assertive"
                        aria-atomic="true"
                        className="space-y-1"
                    >
                        {Object.values(props.errors ?? {})
                            .filter(Boolean)
                            .map((error, index) => (
                                <p
                                    key={index}
                                    className="text-sm text-destructive"
                                >
                                    {error}
                                </p>
                            ))}
                    </div>
                )}

                <section className="grid gap-3 sm:grid-cols-3">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                کالاهای پایه در صفحه
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {parents.length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                تنوع‌های صفحه جاری
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {variants.length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                کل رکوردهای منطبق
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {props.productsPagination.total.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                {props.canManageCatalog && (
                    <Card>
                        <CardHeader>
                            <CardTitle>کالاهای پایه و ویرایش کاتالوگ</CardTitle>
                            <CardDescription>
                                تغییر واحد پس از ثبت موجودی یا سند خرید/فروش
                                توسط سرور رد می‌شود؛ تغییر نام کالای پایه روی نام
                                نمایشی تنوع‌های وابسته نیز اعمال می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {visibleBaseProducts.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    کالای پایه‌ای در فیلتر فعلی وجود ندارد.
                                </p>
                            ) : (
                                visibleBaseProducts.map((product) => (
                                    <div
                                        key={product.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {product.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                SKU: {product.sku} · بارکد:{' '}
                                                {product.barcode ?? 'ثبت‌نشده'} ·
                                                واحد: {product.unit} · نسخه{' '}
                                                {product.revision}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                variant={
                                                    product.status === 'active'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {product.status === 'active'
                                                    ? 'فعال'
                                                    : 'غیرفعال'}
                                            </Badge>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                disabled={busy || detailLoading}
                                                onClick={() =>
                                                    showProductDetail(product)
                                                }
                                            >
                                                جزئیات
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={busy}
                                                onClick={() =>
                                                    beginEditProduct(product)
                                                }
                                            >
                                                ویرایش کالای پایه
                                            </Button>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                )}

                {detailProductId !== null && (
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle>جزئیات و تاریخچه کالا</CardTitle>
                                    <CardDescription>
                                        مانده و گردش انبارهای مجاز، قیمت‌نامه‌ها و
                                        تاریخچهٔ تغییرات کاتالوگ
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={closeProductDetail}
                                >
                                    بستن
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {detailLoading && (
                                <p className="text-sm text-muted-foreground">
                                    در حال دریافت جزئیات از سرور...
                                </p>
                            )}
                            {productDetail && (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                کالای انتخاب‌شده
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {productDetail.product.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                SKU: {productDetail.product.sku}{' '}
                                                · بارکد:{' '}
                                                {productDetail.product
                                                    .barcode ?? '—'}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                کالای پایه
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {productDetail.parent.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                واحد:{' '}
                                                {productDetail.parent.unit} ·
                                                وضعیت:{' '}
                                                {productDetail.product
                                                    .status === 'active'
                                                    ? 'فعال'
                                                    : 'غیرفعال'}
                                            </p>
                                        </div>
                                    </div>
                                    {productDetail.variants.length > 0 && (
                                        <section className="space-y-2">
                                            <h3 className="text-sm font-semibold">
                                                تنوع‌های مرتبط
                                            </h3>
                                            <div className="divide-y rounded-lg border">
                                                {productDetail.variants.map(
                                                    (variant) => (
                                                        <div
                                                            key={variant.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium">
                                                                    {
                                                                        variant.name
                                                                    }
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    SKU:{' '}
                                                                    {
                                                                        variant.sku
                                                                    }{' '}
                                                                    · بارکد:{' '}
                                                                    {variant.barcode ??
                                                                        '—'}
                                                                </p>
                                                            </div>
                                                            <Badge
                                                                variant={
                                                                    variant.status ===
                                                                    'active'
                                                                        ? 'secondary'
                                                                        : 'outline'
                                                                }
                                                            >
                                                                {variant.status ===
                                                                'active'
                                                                    ? 'فعال'
                                                                    : 'غیرفعال'}
                                                            </Badge>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        </section>
                                    )}
                                    <section className="space-y-2">
                                        <h3 className="text-sm font-semibold">
                                            ماندهٔ موجودی
                                        </h3>
                                        {productDetail.balances.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                برای این کالا مانده‌ای در انبارهای
                                                قابل مشاهده ثبت نشده است.
                                            </p>
                                        ) : (
                                            <div className="overflow-x-auto rounded-lg border">
                                                <table className="w-full min-w-[600px] text-sm">
                                                    <thead className="bg-muted/40 text-right">
                                                        <tr>
                                                            <th
                                                                scope="col"
                                                                className="p-2"
                                                            >
                                                                انبار
                                                            </th>
                                                            <th
                                                                scope="col"
                                                                className="p-2"
                                                            >
                                                                کل
                                                            </th>
                                                            <th
                                                                scope="col"
                                                                className="p-2"
                                                            >
                                                                رزروشده
                                                            </th>
                                                            <th
                                                                scope="col"
                                                                className="p-2"
                                                            >
                                                                آزاد
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y">
                                                        {productDetail.balances.map(
                                                            (
                                                                balance,
                                                                index,
                                                            ) => (
                                                                <tr
                                                                    key={
                                                                        balance.productId +
                                                                        '-' +
                                                                        balance.warehouseId +
                                                                        '-' +
                                                                        index
                                                                    }
                                                                >
                                                                    <td className="p-2">
                                                                        {
                                                                            balance.warehouseName
                                                                        }
                                                                    </td>
                                                                    <td className="p-2 tabular-nums">
                                                                        {
                                                                            balance.quantity
                                                                        }
                                                                    </td>
                                                                    <td className="p-2 tabular-nums">
                                                                        {
                                                                            balance.reservedQuantity
                                                                        }
                                                                    </td>
                                                                    <td className="p-2 font-semibold tabular-nums">
                                                                        {
                                                                            balance.availableQuantity
                                                                        }
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </section>
                                    <section className="space-y-2">
                                        <h3 className="text-sm font-semibold">
                                            گردش انبار اخیر
                                        </h3>
                                        {productDetail.movements.length ===
                                        0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                گردشی برای این کالا ثبت نشده است.
                                            </p>
                                        ) : (
                                            <div className="space-y-2">
                                                {productDetail.movements.map(
                                                    (movement) => (
                                                        <div
                                                            key={movement.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium">
                                                                    {
                                                                        movement.type
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        movement.warehouseName
                                                                    }
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    {movement.referenceType ??
                                                                        'بدون مرجع'}
                                                                    {movement.referenceId
                                                                        ? ' #' +
                                                                          movement.referenceId
                                                                        : ''}{' '}
                                                                    ·{' '}
                                                                    {formatPersianDateTime(
                                                                        movement.createdAt,
                                                                    )}
                                                                </p>
                                                            </div>
                                                            <span className="font-semibold tabular-nums">
                                                                {
                                                                    movement.quantity
                                                                }
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </section>
                                    <section className="space-y-2">
                                        <h3 className="text-sm font-semibold">
                                            قیمت‌نامه‌های فعال
                                        </h3>
                                        {productDetail.priceLists.length ===
                                        0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                قیمت فعالی برای کالا در محدوده
                                                مجاز وجود ندارد.
                                            </p>
                                        ) : (
                                            <div className="divide-y rounded-lg border">
                                                {productDetail.priceLists.map(
                                                    (price, index) => (
                                                        <div
                                                            key={
                                                                price.priceListId +
                                                                '-' +
                                                                price.productId +
                                                                '-' +
                                                                index
                                                            }
                                                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium">
                                                                    {
                                                                        price.priceListName
                                                                    }
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    {
                                                                        price.priceListCode
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {price.branchId ===
                                                                    null
                                                                        ? 'کل Workspace'
                                                                        : 'قیمت‌نامه شعبه'}{' '}
                                                                    ·{' '}
                                                                    {price.validFrom ??
                                                                        'بدون شروع'}{' '}
                                                                    تا{' '}
                                                                    {price.validUntil ??
                                                                        'بدون پایان'}
                                                                </p>
                                                            </div>
                                                            <div className="space-y-1 text-left">
                                                                <span className="font-semibold tabular-nums">
                                                                    {productDetail.canViewFinancials
                                                                        ? (price.unitPrice ??
                                                                              '') +
                                                                          ' ' +
                                                                          price.currency
                                                                        : 'مبلغ قیمت‌نامه نیازمند مجوز مشاهده مالی است.'}
                                                                </span>
                                                                <p className="text-xs text-muted-foreground">
                                                                    نسخه{' '}
                                                                    {price.revision.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                </p>
                                                            </div>
                                                            <ol className="mt-2 w-full space-y-1 text-xs text-muted-foreground">
                                                                {price.events
                                                                    .slice(-5)
                                                                    .map(
                                                                        (
                                                                            event,
                                                                        ) => (
                                                                            <li
                                                                                key={
                                                                                    event.revision +
                                                                                    '-' +
                                                                                    event.eventKey +
                                                                                    '-' +
                                                                                    event.occurredAt
                                                                                }
                                                                            >
                                                                                نسخه{' '}
                                                                                {event.revision.toLocaleString(
                                                                                    'fa-IR',
                                                                                )}{' '}
                                                                                ·{' '}
                                                                                {priceEventLabel[
                                                                                    event
                                                                                        .eventKey
                                                                                ] ??
                                                                                    event.eventKey}
                                                                                {productDetail.canViewFinancials &&
                                                                                event.toUnitPrice
                                                                                    ? ' · ' +
                                                                                      (event.fromUnitPrice ??
                                                                                          '—') +
                                                                                      ' ← ' +
                                                                                      event.toUnitPrice +
                                                                                      ' ' +
                                                                                      event.currency
                                                                                    : ''}
                                                                                {' · ' +
                                                                                    (event.actorName ??
                                                                                        'ثبت تاریخی سیستم')}
                                                                                {' · ' +
                                                                                    formatPersianDateTime(
                                                                                        event.occurredAt,
                                                                                    )}
                                                                            </li>
                                                                        ),
                                                                    )}
                                                            </ol>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </section>
                                    <section className="space-y-2">
                                        <h3 className="text-sm font-semibold">
                                            تاریخچهٔ تغییرات کاتالوگ
                                        </h3>
                                        {catalogDetailEvents.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                رویداد کاتالوگی ثبت نشده است.
                                            </p>
                                        ) : (
                                            <ol className="space-y-2">
                                                {catalogDetailEvents.map(
                                                    (event) => (
                                                        <li
                                                            key={event.id}
                                                            className="rounded-lg border p-3 text-sm"
                                                        >
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <span className="font-medium">
                                                                    {
                                                                        event.productName
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        event.eventKey
                                                                    }
                                                                </span>
                                                                <Badge variant="outline">
                                                                    نسخه{' '}
                                                                    {event.fromRevision ??
                                                                        '—'}{' '}
                                                                    ←{' '}
                                                                    {
                                                                        event.toRevision
                                                                    }
                                                                </Badge>
                                                            </div>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {formatPersianDateTime(
                                                                    event.occurredAt,
                                                                )}{' '}
                                                                ·{' '}
                                                                {event.actorName ??
                                                                    'کاربر'}
                                                            </p>
                                                            {Object.keys(
                                                                event.metadata,
                                                            ).length > 0 && (
                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                    {Object.entries(
                                                                        event.metadata,
                                                                    )
                                                                        .map(
                                                                            ([
                                                                                key,
                                                                                value,
                                                                            ]) =>
                                                                                key +
                                                                                ': ' +
                                                                                String(
                                                                                    value,
                                                                                ),
                                                                        )
                                                                        .join(
                                                                            ' · ',
                                                                        )}
                                                                </p>
                                                            )}
                                                        </li>
                                                    ),
                                                )}
                                            </ol>
                                        )}
                                    </section>
                                </>
                            )}
                        </CardContent>
                    </Card>
                )}

                {editingProduct && props.canManageCatalog && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                ویرایش{' '}
                                {editingProduct.parent_product_id === null
                                    ? 'کالای پایه'
                                    : 'تنوع کالا'}
                            </CardTitle>
                            <CardDescription>
                                ذخیره تغییرات با کنترل نسخه و idempotency انجام
                                می‌شود. بارکد در Workspace یکتا است.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={saveProductEdit}
                                className="space-y-3"
                            >
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="grid gap-1 text-sm">
                                        نام
                                        <input
                                            required
                                            maxLength={
                                                editingProduct.parent_product_id ===
                                                null
                                                    ? 180
                                                    : 120
                                            }
                                            value={editName}
                                            onChange={(event) =>
                                                setEditName(event.target.value)
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        />
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        SKU
                                        <input
                                            required
                                            maxLength={80}
                                            dir="ltr"
                                            value={editSku}
                                            onChange={(event) =>
                                                setEditSku(event.target.value)
                                            }
                                            className="h-10 rounded-md border bg-background px-3 text-left"
                                        />
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        بارکد
                                        <input
                                            maxLength={100}
                                            dir="ltr"
                                            value={editBarcode}
                                            onChange={(event) =>
                                                setEditBarcode(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3 text-left"
                                        />
                                    </label>
                                    {editingProduct.parent_product_id ===
                                        null && (
                                        <label className="grid gap-1 text-sm">
                                            واحد اندازه‌گیری
                                            <input
                                                required
                                                maxLength={32}
                                                value={editUnit}
                                                onChange={(event) =>
                                                    setEditUnit(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="text-sm font-medium">
                                            ویژگی‌ها
                                        </span>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                editAttributeRows.length >= 20
                                            }
                                            onClick={() =>
                                                setEditAttributeRows((rows) => [
                                                    ...rows,
                                                    { key: '', value: '' },
                                                ])
                                            }
                                        >
                                            افزودن ویژگی
                                        </Button>
                                    </div>
                                    {editAttributeRows.map((row, index) => (
                                        <div
                                            key={index}
                                            className="grid grid-cols-[1fr_1fr_auto] gap-2"
                                        >
                                            <input
                                                maxLength={60}
                                                aria-label="نام ویژگی"
                                                placeholder="نام ویژگی"
                                                value={row.key}
                                                onChange={(event) =>
                                                    setEditAttributeRows(
                                                        (rows) =>
                                                            rows.map(
                                                                (item, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...item,
                                                                              key: event
                                                                                  .target
                                                                                  .value,
                                                                          }
                                                                        : item,
                                                            ),
                                                    )
                                                }
                                                className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                                            />
                                            <input
                                                maxLength={100}
                                                aria-label="مقدار ویژگی"
                                                placeholder="مقدار"
                                                value={row.value}
                                                onChange={(event) =>
                                                    setEditAttributeRows(
                                                        (rows) =>
                                                            rows.map(
                                                                (item, i) =>
                                                                    i === index
                                                                        ? {
                                                                              ...item,
                                                                              value: event
                                                                                  .target
                                                                                  .value,
                                                                          }
                                                                        : item,
                                                            ),
                                                    )
                                                }
                                                className="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    editAttributeRows.length ===
                                                    1
                                                }
                                                onClick={() =>
                                                    setEditAttributeRows(
                                                        (rows) =>
                                                            rows.filter(
                                                                (_, i) =>
                                                                    i !== index,
                                                            ),
                                                    )
                                                }
                                            >
                                                حذف
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            busy ||
                                            !editName.trim() ||
                                            !editSku.trim()
                                        }
                                    >
                                        ذخیره تغییرات
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={cancelEditProduct}
                                    >
                                        انصراف
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <Layers3 className="ml-2 inline size-5" />
                            تنوع‌های ثبت‌شده
                        </CardTitle>
                        <CardDescription>
                            SKU و ویژگی‌ها از کاتالوگ مرکزی خوانده می‌شوند؛ موجودی
                            از گردش انبار مشترک می‌آید.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <div role="group" aria-label="فیلترهای سروری کاتالوگ">
                            <form
                                onSubmit={applyCatalogFilters}
                                className="space-y-3 rounded-lg border p-3"
                            >
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    <label className="grid gap-1 text-sm">
                                        جست‌وجوی نام، SKU یا بارکد
                                        <span className="relative">
                                            <Search className="absolute top-3 right-3 size-4 text-muted-foreground" />
                                            <input
                                                value={query}
                                                maxLength={100}
                                                onChange={(event) =>
                                                    setQuery(event.target.value)
                                                }
                                                placeholder="عبارت جست‌وجو"
                                                className="h-10 w-full rounded-md border bg-background pr-9 pl-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            />
                                        </span>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        وضعیت
                                        <select
                                            value={statusFilter}
                                            onChange={(event) =>
                                                setStatusFilter(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="">
                                                همه وضعیت‌ها
                                            </option>
                                            <option value="active">فعال</option>
                                            <option value="inactive">
                                                غیرفعال
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        نوع کالا
                                        <select
                                            value={typeFilter}
                                            onChange={(event) =>
                                                setTypeFilter(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="">همه انواع</option>
                                            <option value="product">کالا</option>
                                            <option value="service">
                                                خدمت
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        شعبه موجودی
                                        <select
                                            value={branchFilter}
                                            onChange={(event) =>
                                                setBranchFilter(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="">
                                                همه شعب مجاز
                                            </option>
                                            {props.branches.map((branch) => (
                                                <option
                                                    key={branch.id}
                                                    value={branch.id}
                                                >
                                                    {branch.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        مرتب‌سازی
                                        <select
                                            value={sortFilter}
                                            onChange={(event) =>
                                                setSortFilter(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="name">نام</option>
                                            <option value="sku">SKU</option>
                                            <option value="newest">
                                                جدیدترین
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1 text-sm">
                                        تعداد در هر صفحه
                                        <select
                                            value={perPage}
                                            onChange={(event) =>
                                                setPerPage(event.target.value)
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="10">۱۰</option>
                                            <option value="20">۲۰</option>
                                            <option value="50">۵۰</option>
                                            <option value="100">۱۰۰</option>
                                        </select>
                                    </label>
                                </div>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p
                                        role="status"
                                        aria-live="polite"
                                        aria-atomic="true"
                                        className="text-xs text-muted-foreground"
                                    >
                                        نمایش{' '}
                                        {props.productsPagination.from?.toLocaleString(
                                            'fa-IR',
                                        ) ?? '۰'}{' '}
                                        تا{' '}
                                        {props.productsPagination.to?.toLocaleString(
                                            'fa-IR',
                                        ) ?? '۰'}{' '}
                                        از{' '}
                                        {props.productsPagination.total.toLocaleString(
                                            'fa-IR',
                                        )}{' '}
                                        رکورد
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={filtering}
                                        >
                                            {filtering
                                                ? 'در حال بارگذاری…'
                                                : 'اعمال فیلترها'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={filtering}
                                            onClick={resetCatalogFilters}
                                        >
                                            پاک‌کردن فیلترها
                                        </Button>
                                    </div>
                                </div>
                            </form>
                        </div>
                        {variants.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                {props.productsPagination.total === 0
                                    ? 'رکوردی با فیلترهای انتخاب‌شده پیدا نشد.'
                                    : 'در صفحه فعلی تنوعی وجود ندارد؛ صفحه بعدی یا فیلترهای دیگر را بررسی کنید.'}
                            </p>
                        ) : (
                            variants.map((product) => {
                                const balances =
                                    stockByProduct.get(product.id) ?? [];
                                const attributes =
                                    typeof product.attributes === 'string'
                                        ? product.attributes
                                        : JSON.stringify(
                                              product.attributes ?? {},
                                          );
                                return (
                                    <article
                                        key={product.id}
                                        className="space-y-2 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <h3 className="font-semibold">
                                                    {product.name}
                                                </h3>
                                                <p className="text-xs text-muted-foreground">
                                                    SKU: {product.sku} · بارکد:{' '}
                                                    {product.barcode ||
                                                        'ثبت‌نشده'}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    ویژگی‌ها: {attributes}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant={
                                                        product.status ===
                                                        'active'
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                >
                                                    {product.status === 'active'
                                                        ? 'فعال'
                                                        : 'غیرفعال'}
                                                </Badge>
                                                {props.canManageCatalog && (
                                                    <>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                beginEditProduct(
                                                                    product,
                                                                )
                                                            }
                                                        >
                                                            ویرایش
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                toggleVariant(
                                                                    product,
                                                                )
                                                            }
                                                        >
                                                            {product.status ===
                                                            'active'
                                                                ? 'غیرفعال‌سازی'
                                                                : 'فعال‌سازی'}
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {balances.length ? (
                                                balances.map((balance) => (
                                                    <div
                                                        key={balance.id}
                                                        className="rounded-lg bg-muted/30 p-3 text-sm"
                                                    >
                                                        <p className="font-medium">
                                                            <Warehouse className="ml-1 inline size-4" />
                                                            {
                                                                balance.warehouseName
                                                            }
                                                        </p>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            موجود:{' '}
                                                            {balance.quantity} ·
                                                            رزروشده:{' '}
                                                            {
                                                                balance.reservedQuantity
                                                            }{' '}
                                                            · قابل فروش:{' '}
                                                            {
                                                                balance.availableQuantity
                                                            }
                                                        </p>
                                                    </div>
                                                ))
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    برای این تنوع موجودی ثبت
                                                    نشده است.
                                                </p>
                                            )}
                                        </div>
                                    </article>
                                );
                            })
                        )}
                        <nav
                            aria-label="صفحه‌بندی کاتالوگ"
                            className="flex flex-wrap items-center justify-between gap-3 border-t pt-3"
                        >
                            <p className="text-xs text-muted-foreground">
                                صفحه{' '}
                                {props.productsPagination.currentPage.toLocaleString(
                                    'fa-IR',
                                )}{' '}
                                از{' '}
                                {props.productsPagination.lastPage.toLocaleString(
                                    'fa-IR',
                                )}
                            </p>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        filtering ||
                                        props.productsPagination.currentPage <=
                                            1
                                    }
                                    onClick={() =>
                                        visitCatalogPage(
                                            props.productsPagination
                                                .currentPage - 1,
                                        )
                                    }
                                >
                                    صفحه قبل
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        filtering ||
                                        !props.productsPagination.hasMorePages
                                    }
                                    onClick={() =>
                                        visitCatalogPage(
                                            props.productsPagination
                                                .currentPage + 1,
                                        )
                                    }
                                >
                                    صفحه بعد
                                </Button>
                            </div>
                        </nav>
                        {parents.length === 0 && props.canManageCatalog && (
                            <p
                                role="status"
                                className="text-xs text-muted-foreground"
                            >
                                برای ایجاد تنوع، کالای پایه فعال باید در صفحه
                                فعلی دیده شود؛ فیلترها را تنظیم یا صفحه را عوض
                                کنید.
                            </p>
                        )}
                    </CardContent>
                </Card>

                {(props.canManageCatalog || props.canManagePriceLists) && (
                    <section className="grid gap-4 xl:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    <Plus className="ml-2 inline size-5" />
                                    ایجاد تنوع کالا
                                </CardTitle>
                                <CardDescription>
                                    تنوع به کالای پایه متصل می‌شود و کد SKU مستقل
                                    دارد.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitVariant}
                                    className="space-y-3"
                                >
                                    <label className="grid gap-1 text-sm">
                                        کالای پایه
                                        <select
                                            required
                                            value={parentId}
                                            onChange={(event) =>
                                                setParentId(event.target.value)
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        >
                                            <option value="">انتخاب کالا</option>
                                            {parents.map((product) => (
                                                <option
                                                    key={product.id}
                                                    value={product.id}
                                                >
                                                    {product.name} ·{' '}
                                                    {product.sku}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-sm">
                                            نام تنوع
                                            <input
                                                required
                                                maxLength={120}
                                                value={variantName}
                                                onChange={(event) =>
                                                    setVariantName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            SKU یکتا
                                            <input
                                                required
                                                maxLength={100}
                                                value={variantSku}
                                                onChange={(event) =>
                                                    setVariantSku(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                    </div>
                                    <label className="grid gap-1 text-sm">
                                        بارکد (اختیاری)
                                        <input
                                            maxLength={100}
                                            value={variantBarcode}
                                            onChange={(event) =>
                                                setVariantBarcode(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-10 rounded-md border bg-background px-3"
                                        />
                                    </label>
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <span className="text-sm font-medium">
                                                ویژگی‌ها
                                            </span>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setAttributeRows((rows) => [
                                                        ...rows,
                                                        { key: '', value: '' },
                                                    ])
                                                }
                                            >
                                                افزودن ویژگی
                                            </Button>
                                        </div>
                                        {attributeRows.map((row, index) => (
                                            <div
                                                key={index}
                                                className="grid grid-cols-2 gap-2"
                                            >
                                                <input
                                                    maxLength={60}
                                                    aria-label="نام ویژگی"
                                                    placeholder="مثلاً رنگ"
                                                    value={row.key}
                                                    onChange={(event) =>
                                                        setAttributeRows(
                                                            (rows) =>
                                                                rows.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  key: event
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : item,
                                                                ),
                                                        )
                                                    }
                                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                                />
                                                <input
                                                    maxLength={100}
                                                    aria-label="مقدار ویژگی"
                                                    placeholder="مثلاً مشکی"
                                                    value={row.value}
                                                    onChange={(event) =>
                                                        setAttributeRows(
                                                            (rows) =>
                                                                rows.map(
                                                                    (item, i) =>
                                                                        i ===
                                                                        index
                                                                            ? {
                                                                                  ...item,
                                                                                  value: event
                                                                                      .target
                                                                                      .value,
                                                                              }
                                                                            : item,
                                                                ),
                                                        )
                                                    }
                                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            busy ||
                                            !props.canManageCatalog ||
                                            !parentId ||
                                            !variantName.trim() ||
                                            !variantSku.trim()
                                        }
                                    >
                                        ثبت تنوع
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    <Tag className="ml-2 inline size-5" />
                                    ایجاد فهرست قیمت
                                </CardTitle>
                                <CardDescription>
                                    فهرست می‌تواند در سطح Workspace یا یک شعبه
                                    تعریف شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitPriceList}
                                    className="space-y-3"
                                >
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-sm">
                                            کد فهرست
                                            <input
                                                required
                                                maxLength={64}
                                                value={priceListCode}
                                                onChange={(event) =>
                                                    setPriceListCode(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            نام فهرست
                                            <input
                                                required
                                                maxLength={150}
                                                value={priceListName}
                                                onChange={(event) =>
                                                    setPriceListName(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-sm">
                                            ارز (کد سه‌حرفی)
                                            <input
                                                required
                                                minLength={3}
                                                maxLength={3}
                                                value={priceCurrency}
                                                onChange={(event) =>
                                                    setPriceCurrency(
                                                        event.target.value.toUpperCase(),
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            دامنه شعبه
                                            <select
                                                value={priceBranch}
                                                onChange={(event) =>
                                                    setPriceBranch(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            >
                                                {props.canManageCatalog && (
                                                    <option value="">
                                                        کل Workspace
                                                    </option>
                                                )}
                                                {editableBranches.map(
                                                    (branch) => (
                                                        <option
                                                            key={branch.id}
                                                            value={branch.id}
                                                        >
                                                            {branch.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-sm">
                                            شروع اعتبار
                                            <Input
                                                type="date"
                                                value={validFrom}
                                                onChange={(event) =>
                                                    setValidFrom(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            پایان اعتبار
                                            <Input
                                                type="date"
                                                min={validFrom || undefined}
                                                value={validUntil}
                                                onChange={(event) =>
                                                    setValidUntil(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-10 rounded-md border bg-background px-3"
                                            />
                                        </label>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            busy ||
                                            !props.canManagePriceLists ||
                                            !priceListCode.trim() ||
                                            !priceListName.trim() ||
                                            (!props.canManageCatalog &&
                                                !priceBranch)
                                        }
                                    >
                                        ثبت فهرست قیمت
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </section>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>فهرست‌های قیمت و نرخ کالا</CardTitle>
                        <CardDescription>
                            قیمت‌ها با ارز فهرست ثبت می‌شوند؛ این بخش مبلغ فروش یا
                            سند مالی ایجاد نمی‌کند.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {props.priceLists.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                فهرست قیمتی ثبت نشده است.
                            </p>
                        ) : (
                            props.priceLists.map((list) => (
                                <article
                                    key={list.id}
                                    className="space-y-2 rounded-lg border p-3"
                                >
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <div>
                                            <h3 className="font-semibold">
                                                {list.name}
                                            </h3>
                                            <p className="text-xs text-muted-foreground">
                                                {list.code} · {list.currency} ·{' '}
                                                {list.branchId
                                                    ? 'شعبه ' + list.branchId
                                                    : 'کل Workspace'}
                                            </p>
                                        </div>
                                        <Badge variant="outline">
                                            {list.status}
                                        </Badge>
                                    </div>
                                    <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                                        <span>
                                            از:{' '}
                                            {list.validFrom || 'بدون محدودیت'}
                                        </span>
                                        <span>
                                            تا:{' '}
                                            {list.validUntil || 'بدون محدودیت'}
                                        </span>
                                        <span>
                                            {list.items.length.toLocaleString(
                                                'fa-IR',
                                            )}{' '}
                                            قلم قیمت‌گذاری‌شده
                                        </span>
                                    </div>
                                    {list.items.map((item) => (
                                        <div
                                            key={item.productId}
                                            className="space-y-1 text-xs"
                                        >
                                            <p>
                                                {props.products.find(
                                                    (product) =>
                                                        product.id ===
                                                        item.productId,
                                                )?.name ??
                                                    'کالای #' + item.productId}
                                                :{' '}
                                                {props.canViewFinancials
                                                    ? (item.unitPrice ?? '') +
                                                      ' ' +
                                                      list.currency
                                                    : 'مبلغ قیمت‌نامه نیازمند مجوز مشاهده مالی است.'}
                                                {' · نسخه ' +
                                                    item.revision.toLocaleString(
                                                        'fa-IR',
                                                    )}
                                            </p>
                                            <ol className="space-y-1 pr-3 text-muted-foreground">
                                                {item.events
                                                    .slice(-3)
                                                    .map((event) => (
                                                        <li
                                                            key={
                                                                event.revision +
                                                                '-' +
                                                                event.eventKey +
                                                                '-' +
                                                                event.occurredAt
                                                            }
                                                        >
                                                            نسخه{' '}
                                                            {event.revision.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            ·{' '}
                                                            {priceEventLabel[
                                                                event.eventKey
                                                            ] ?? event.eventKey}
                                                            {props.canViewFinancials &&
                                                            event.toUnitPrice
                                                                ? ' · ' +
                                                                  (event.fromUnitPrice ??
                                                                      '—') +
                                                                  ' ← ' +
                                                                  event.toUnitPrice +
                                                                  ' ' +
                                                                  event.currency
                                                                : ''}
                                                            {' · ' +
                                                                formatPersianDateTime(
                                                                    event.occurredAt,
                                                                )}
                                                        </li>
                                                    ))}
                                            </ol>
                                        </div>
                                    ))}
                                </article>
                            ))
                        )}
                        {props.canManagePriceLists && (
                            <form
                                onSubmit={savePrice}
                                className="grid gap-2 rounded-lg bg-muted/30 p-3 sm:grid-cols-4"
                            >
                                <select
                                    required
                                    value={selectedList}
                                    onChange={(event) =>
                                        setSelectedList(event.target.value)
                                    }
                                    className="h-10 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">فهرست قیمت</option>
                                    {editablePriceLists
                                        .filter(
                                            (list) => list.status === 'active',
                                        )
                                        .map((list) => (
                                            <option
                                                key={list.id}
                                                value={list.id}
                                            >
                                                {list.name} · {list.currency}
                                            </option>
                                        ))}
                                </select>
                                <select
                                    required
                                    value={selectedProduct}
                                    onChange={(event) =>
                                        setSelectedProduct(event.target.value)
                                    }
                                    className="h-10 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">کالا</option>
                                    {props.products
                                        .filter(
                                            (product) =>
                                                product.status === 'active',
                                        )
                                        .map((product) => (
                                            <option
                                                key={product.id}
                                                value={product.id}
                                            >
                                                {product.name}
                                            </option>
                                        ))}
                                </select>
                                <input
                                    required
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    value={unitPrice}
                                    onChange={(event) =>
                                        setUnitPrice(event.target.value)
                                    }
                                    placeholder="قیمت واحد"
                                    className="h-10 rounded-md border bg-background px-3 text-sm"
                                />
                                <Button
                                    type="submit"
                                    disabled={
                                        busy ||
                                        !selectedList ||
                                        !selectedProduct ||
                                        !unitPrice
                                    }
                                >
                                    ثبت / به‌روزرسانی قیمت
                                </Button>
                            </form>
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>رزرو موجودی سفارش‌های فروش</CardTitle>
                        <CardDescription>
                            رزرو یا آزادسازی موجودی روی سفارش واقعی انجام می‌شود؛
                            رزرو، سند فروش یا درآمد جدید ایجاد نمی‌کند.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {props.salesOrders.length === 0 ? (
                            <p className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                سفارش فروشی برای این دامنه در دسترس نیست.
                            </p>
                        ) : (
                            props.salesOrders.map((order) => {
                                const activeReservations =
                                    order.reservations.filter(
                                        (reservation) =>
                                            reservation.status === 'reserved',
                                    );
                                return (
                                    <article
                                        key={order.id}
                                        className="space-y-2 rounded-lg border p-3"
                                    >
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <div>
                                                <h3 className="font-semibold">
                                                    سفارش {order.number}
                                                </h3>
                                                <p className="text-xs text-muted-foreground">
                                                    {order.customerName ||
                                                        'مشتری ثبت‌نشده'}{' '}
                                                    · {order.warehouseName} ·{' '}
                                                    {order.status}
                                                </p>
                                            </div>
                                            <strong className="text-sm tabular-nums">
                                                {order.totalAmount}{' '}
                                                {order.currency}
                                            </strong>
                                        </div>
                                        {order.reservations.length > 0 && (
                                            <div className="space-y-1 text-xs">
                                                {order.reservations.map(
                                                    (reservation) => (
                                                        <div
                                                            key={reservation.id}
                                                            className="space-y-1"
                                                        >
                                                            <p>
                                                                {
                                                                    reservation.productName
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    reservation.sku
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    reservation.quantity
                                                                }{' '}
                                                                ·{' '}
                                                                {reservation.status ===
                                                                'reserved'
                                                                    ? 'رزروشده'
                                                                    : reservation.status ===
                                                                        'released'
                                                                      ? 'آزادشده'
                                                                      : 'مصرف‌شده'}
                                                            </p>
                                                            {reservation.events
                                                                ?.length >
                                                                0 && (
                                                                <details className="pr-3">
                                                                    <summary className="cursor-pointer text-muted-foreground">
                                                                        تاریخچه
                                                                        رزرو (
                                                                        {
                                                                            reservation
                                                                                .events
                                                                                .length
                                                                        }
                                                                        )
                                                                    </summary>
                                                                    <ol className="mt-1 space-y-1 border-r pr-3">
                                                                        {reservation.events.map(
                                                                            (
                                                                                event,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        event.id
                                                                                    }
                                                                                >
                                                                                    {event.toStatus ===
                                                                                    'reserved'
                                                                                        ? 'رزرو شد'
                                                                                        : event.toStatus ===
                                                                                            'released'
                                                                                          ? 'آزاد شد'
                                                                                          : event.toStatus ===
                                                                                              'consumed'
                                                                                            ? 'مصرف شد'
                                                                                            : event.toStatus}{' '}
                                                                                    ·{' '}
                                                                                    {formatPersianDateTime(
                                                                                        event.occurredAt,
                                                                                    )}{' '}
                                                                                    ·{' '}
                                                                                    {event.actorName ??
                                                                                        'کاربر'}
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ol>
                                                                </details>
                                                            )}
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                        {order.canManageStock &&
                                            order.status === 'draft' && (
                                                <div className="flex flex-wrap gap-2">
                                                    {activeReservations.length ===
                                                    0 ? (
                                                        <Button
                                                            size="sm"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                changeStockReservation(
                                                                    order,
                                                                    'reserve',
                                                                )
                                                            }
                                                        >
                                                            رزرو موجودی
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                changeStockReservation(
                                                                    order,
                                                                    'release',
                                                                )
                                                            }
                                                        >
                                                            آزادسازی رزروهای
                                                            فعال
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                    </article>
                                );
                            })
                        )}
                    </CardContent>
                </Card>
                <p className="text-xs leading-5 text-muted-foreground">
                    موجودی فقط از مانده انبار و رزروهای واقعی خوانده می‌شود.
                    بارکد در محدوده همین Workspace یکتا است؛ ایجاد و ویرایش کالای
                    پایه و تنوع همگی از کنترل تکرار سمت سرور عبور می‌کنند.
                </p>
            </main>
        </>
    );
}
