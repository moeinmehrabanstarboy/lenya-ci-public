import { Head, Link, router, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import type { FormDataConvertible } from '@inertiajs/core';
import { useState, type FormEvent } from 'react';
import { CheckCircle2, Coffee, Plus, RefreshCw, Utensils } from 'lucide-react';

import {
    compareDecimalAmounts,
    remainingDecimalAmount,
    sumDecimalAmounts,
} from '@/lib/finance';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import WorkspaceBranchSwitcher from '@/components/workspaces/core/WorkspaceBranchSwitcher';
import { MoneyInput } from '@/components/ui/money-input';
import { default as Card } from '@/components/workspaces/core/BusinessTaskCard';
import {
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type MenuCategory = {
    id: number;
    name: string;
    sort_order: number;
    status: string;
    revision: number;
};
type MenuItem = {
    id: number;
    category_id: number;
    name: string;
    description: string | null;
    price: string | number | null;
    currency: string;
    is_available: boolean;
    revision: number;
    category_status: string;
};
type DiningArea = { id: number; name: string };
type DiningTable = {
    id: number;
    area_id: number;
    table_number: string;
    capacity: number;
    status: string;
    revision: number;
};
type ArrivedReservation = {
    id: number;
    guestName: string;
    tableId: number;
    tableNumber: string;
    startsAt: string;
    endsAt: string;
    revision: number;
};
type OrderLineDraft = {
    key: string;
    menuItemId: number;
    quantity: number;
    modifierIds: number[];
};
type Modifier = {
    id: number;
    group_id: number;
    name: string;
    price_delta: string | number | null;
    currency: string;
    is_available: boolean;
    revision: number;
    group_status: string;
};
type OrderItem = {
    id: number;
    item_name: string;
    quantity: number;
    unit_price: string | number | null;
    currency: string;
    notes: string | null;
    modifiers: {
        id: number;
        modifier_name: string;
        price_delta: string | number | null;
        currency: string;
    }[];
};
type OrderEvent = {
    id: number;
    fromStatus: string | null;
    toStatus: string;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type ConfigurationEvent = {
    id: number;
    branchId: number | null;
    subjectType: string;
    subjectId: number;
    fromState: string | null;
    toState: string;
    reason: string | null;
    actorName: string | null;
    occurredAt: string;
};
type OrderSettlement = {
    amount: string;
    currency: string;
    settledAt: string;
    ledgerEntryId: number;
};
type RestaurantBill = {
    id: number;
    billNumber: string;
    label: string;
    currency: string;
    subtotalAmount: string;
    discountType: 'none' | 'fixed' | 'percent';
    discountValue: string;
    discountAmount: string;
    taxRate: string;
    taxAmount: string;
    totalAmount: string;
    paidAmount: string;
    remainingAmount: string;
    status: 'open' | 'partial' | 'settled';
    revision: number;
    items: {
        id: number;
        orderItemId: number;
        itemName: string;
        quantity: string;
        unitAmount: string;
        lineTotal: string;
        currency: string;
    }[];
    payments: {
        amount: string;
        currency: string;
        settledAt: string;
        ledgerEntryId: number;
    }[];
};
type BillDraft = {
    key: string;
    label: string;
    discountType: 'none' | 'fixed' | 'percent';
    discountValue: string;
    taxRate: string;
    quantities: Record<number, string>;
};
type FinancialAccount = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type RestaurantInventory = {
    canManage: boolean;
    warehouseId: number | null;
    settingRevision: number | null;
    warehouses: { id: number; name: string; code: string }[];
    products: {
        id: number;
        sku: string;
        name: string;
        unit: string;
        availableQuantity: string;
    }[];
    recipes: {
        menuItemId: number;
        revision: number;
        isActive: boolean;
        ingredients: {
            productId: number;
            productName: string;
            quantityPerServing: string;
            unit: string;
        }[];
    }[];
};
type RecipeAvailabilityPreview = {
    menuItemId: number;
    menuItemName: string;
    recipeRevision: number;
    servings: number;
    warehouseId: number;
    warehouseName: string;
    canProduce: boolean;
    previewOnly: boolean;
    ingredients: {
        productId: number;
        productName: string;
        requiredQuantity: string;
        availableQuantity: string;
        shortfallQuantity: string;
        unit: string;
        sufficient: boolean;
    }[];
};
type RestaurantOrder = {
    id: number;
    table_id: number | null;
    channel: string;
    status: string;
    revision: number;
    currency: string;
    notes: string | null;
    created_at: string;
    totalAmount: string | null;
    settlement: OrderSettlement | null;
    bills: RestaurantBill[];
    items: OrderItem[];
    events: OrderEvent[];
};
type PageProps = {
    workspace: { id: number; name: string; currency: string };
    branch: { id: number; name: string };
    availableBranches: {
        id: number;
        name: string;
        code: string;
        isMain: boolean;
        isActive: boolean;
    }[];
    menuCategories: MenuCategory[];
    menuItems: MenuItem[];
    modifierGroups: {
        id: number;
        name: string;
        min_selections: number;
        max_selections: number;
        status: string;
        revision: number;
    }[];
    modifiers: Modifier[];
    menuItemModifierGroups: { menu_item_id: number; group_id: number }[];
    areas: DiningArea[];
    tables: DiningTable[];
    arrivedReservations: ArrivedReservation[];
    orders: RestaurantOrder[];
    configurationEvents: ConfigurationEvent[];
    restaurantInventory: RestaurantInventory;
    canManage: boolean;
    canSettle: boolean;
    canViewFinance: boolean;
    financialAccounts: FinancialAccount[];
    incomeCategories: { id: number; name: string }[];
    errors?: Record<string, string>;
    pageMode?: 'all' | 'menu' | 'floor' | 'billing';
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'restaurant-' +
        Date.now().toString(36) +
        '-' +
        Math.random().toString(36).slice(2);
const money = (value: string | number | null, currency: string) =>
    value === null
        ? 'نیازمند مجوز مشاهده مالی'
        : String(value) + ' ' + currency;
const orderStatus: Record<string, string> = {
    submitted: 'ثبت‌شده',
    confirmed: 'تأییدشده',
    preparing: 'در حال آماده‌سازی',
    ready: 'آماده تحویل',
    completed: 'تکمیل‌شده',
    cancelled: 'لغوشده',
    settled: 'تسویه‌شده',
};
const tableStatus: Record<string, string> = {
    available: 'آزاد',
    occupied: 'در حال سرویس',
    awaiting_payment: 'منتظر تسویه',
    out_of_service: 'خارج از سرویس',
};

export default function RestaurantLiveOperations() {
    const props = usePage().props as unknown as PageProps;
    const {
        workspace,
        branch,
        menuCategories,
        menuItems,
        modifierGroups,
        modifiers,
        menuItemModifierGroups,
        areas,
        tables,
        arrivedReservations,
        orders,
    } = props;
    const pageMode = props.pageMode ?? 'all';
    const pageTitle =
        pageMode === 'menu'
            ? 'مدیریت منوی رستوران'
            : pageMode === 'floor'
              ? 'مدیریت سالن و میزها'
              : pageMode === 'billing'
                ? 'صورتحساب و پرداخت‌ها'
                : 'عملیات رستوران و کافه';
    const base =
        '/workspaces/' +
        workspace.id +
        '/branches/' +
        branch.id +
        '/restaurant';

    const [categoryName, setCategoryName] = useState('');
    const [itemName, setItemName] = useState('');
    const [itemCategory, setItemCategory] = useState('');
    const [itemPrice, setItemPrice] = useState('');
    const [inventoryWarehouseId, setInventoryWarehouseId] = useState(
        props.restaurantInventory.warehouseId
            ? String(props.restaurantInventory.warehouseId)
            : '',
    );
    const [recipeMenuItemId, setRecipeMenuItemId] = useState('');
    const [recipeProductId, setRecipeProductId] = useState('');
    const [recipeQuantity, setRecipeQuantity] = useState('1');
    const [recipeIsActive, setRecipeIsActive] = useState(true);
    const [recipeIngredients, setRecipeIngredients] = useState<
        { product_id: number; quantity_per_serving: string }[]
    >([]);
    const [previewServings, setPreviewServings] = useState('1');
    const [recipePreview, setRecipePreview] =
        useState<RecipeAvailabilityPreview | null>(null);
    const [previewingRecipe, setPreviewingRecipe] = useState(false);
    const [recipePreviewError, setRecipePreviewError] = useState('');
    const [areaName, setAreaName] = useState('');
    const [tableNumber, setTableNumber] = useState('');
    const [tableArea, setTableArea] = useState('');
    const [tableCapacity, setTableCapacity] = useState('2');
    const [tableReasons, setTableReasons] = useState<Record<number, string>>(
        {},
    );
    const [channel, setChannel] = useState('dine_in');
    const [orderTable, setOrderTable] = useState('');
    const [orderReservation, setOrderReservation] = useState('');
    const [orderLines, setOrderLines] = useState<OrderLineDraft[]>([]);
    const [orderMenuItem, setOrderMenuItem] = useState('');
    const [quantity, setQuantity] = useState('1');
    const [orderNotes, setOrderNotes] = useState('');
    const [modifierGroupName, setModifierGroupName] = useState('');
    const [modifierMin, setModifierMin] = useState('0');
    const [modifierMax, setModifierMax] = useState('1');
    const [modifierGroupId, setModifierGroupId] = useState('');
    const [modifierName, setModifierName] = useState('');
    const [modifierPrice, setModifierPrice] = useState('0');
    const [attachItemId, setAttachItemId] = useState('');
    const [attachGroupId, setAttachGroupId] = useState('');
    const [selectedModifierIds, setSelectedModifierIds] = useState<number[]>(
        [],
    );
    const [cancelReason, setCancelReason] = useState<Record<number, string>>(
        {},
    );
    const [settlementAccounts, setSettlementAccounts] = useState<
        Record<number, string>
    >({});
    const [settlementCategories, setSettlementCategories] = useState<
        Record<number, string>
    >({});
    const [billDrafts, setBillDrafts] = useState<Record<number, BillDraft[]>>(
        {},
    );
    const [billPaymentAmounts, setBillPaymentAmounts] = useState<
        Record<number, string>
    >({});
    const [billPaymentAccounts, setBillPaymentAccounts] = useState<
        Record<number, string>
    >({});
    const [billPaymentCategories, setBillPaymentCategories] = useState<
        Record<number, string>
    >({});
    const [notice, setNotice] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const activeCategories = menuCategories.filter(
        (category) => category.status === 'active',
    );
    const activeModifierGroups = modifierGroups.filter(
        (group) => group.status === 'active',
    );
    const availableItems = menuItems.filter(
        (item) => item.is_available && item.category_status === 'active',
    );
    const availableTables = tables.filter(
        (table) => table.status === 'available',
    );
    const selectedOrderReservation = arrivedReservations.find(
        (reservation) => String(reservation.id) === orderReservation,
    );
    const selectedMenuItem = availableItems.find(
        (item) => String(item.id) === orderMenuItem,
    );
    const assignedGroupIds = new Set(
        menuItemModifierGroups
            .filter((link) => link.menu_item_id === selectedMenuItem?.id)
            .map((link) => link.group_id),
    );
    const selectedModifierGroups = activeModifierGroups.filter((group) =>
        assignedGroupIds.has(group.id),
    );
    const selectedItemModifiers = modifiers.filter(
        (modifier) =>
            modifier.is_available &&
            modifier.group_status === 'active' &&
            assignedGroupIds.has(modifier.group_id),
    );
    const configurationHistory = (subjectType: string, subjectId: number) =>
        props.configurationEvents
            .filter(
                (event) =>
                    event.subjectType === subjectType &&
                    event.subjectId === subjectId,
            )
            .slice(0, 6);
    const configurationStateLabel = (state: string | null) =>
        (
            {
                active: 'فعال',
                inactive: 'غیرفعال',
                available: 'موجود',
                unavailable: 'ناموجود',
                out_of_service: 'خارج از سرویس',
            } as Record<string, string>
        )[state ?? ''] ??
        state ??
        '—';

    function post(
        path: string,
        data: Record<string, FormDataConvertible>,
        successMessage: string,
        reset?: () => void,
    ) {
        if (!props.canManage || submitting) return;
        setSubmitting(true);
        router.post(base + path, data, {
            preserveScroll: true,
            onSuccess: () => {
                setNotice(successMessage);
                reset?.();
            },
            onError: () =>
                setNotice('عملیات انجام نشد؛ خطاهای سرور را بررسی کنید.'),
            onFinish: () => setSubmitting(false),
        });
    }

    const selectedRecipe = props.restaurantInventory.recipes.find(
        (recipe) => recipe.menuItemId === Number(recipeMenuItemId),
    );

    function selectRecipeMenuItem(value: string) {
        setRecipeMenuItemId(value);
        const recipe = props.restaurantInventory.recipes.find(
            (candidate) => candidate.menuItemId === Number(value),
        );
        setRecipeIngredients(
            recipe?.ingredients.map((ingredient) => ({
                product_id: ingredient.productId,
                quantity_per_serving: ingredient.quantityPerServing,
            })) ?? [],
        );
        setRecipeIsActive(recipe?.isActive ?? true);
        setRecipePreview(null);
        setRecipePreviewError('');
    }

    function addRecipeIngredient() {
        const productId = Number(recipeProductId);
        const quantityValue = recipeQuantity.trim();
        if (
            !productId ||
            !/^(?:0|[1-9]\d*)(?:\.\d{1,4})?$/.test(quantityValue) ||
            Number(quantityValue) <= 0
        ) {
            setNotice(
                'کالا و مقدار مثبت با حداکثر چهار رقم اعشار را انتخاب کنید.',
            );
            return;
        }
        if (
            recipeIngredients.some(
                (ingredient) => ingredient.product_id === productId,
            )
        ) {
            setNotice(
                'هر ماده اولیه فقط یک‌بار در هر نسخه دستور ساخت ثبت می‌شود.',
            );
            return;
        }
        setRecipeIngredients((current) => [
            ...current,
            {
                product_id: productId,
                quantity_per_serving: quantityValue,
            },
        ]);
        setRecipeProductId('');
        setRecipeQuantity('1');
        setRecipePreview(null);
        setRecipePreviewError('');
        setNotice('ماده اولیه به پیش‌نویس دستور ساخت اضافه شد.');
    }

    function saveInventoryWarehouse(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!props.canManage || submitting || !inventoryWarehouseId) return;
        setSubmitting(true);
        router.put(
            base + '/inventory/warehouse',
            {
                warehouse_id: Number(inventoryWarehouseId),
                expected_revision:
                    props.restaurantInventory.settingRevision ?? 0,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        'انبار مواد اولیه به این شعبه متصل شد و نسخه تنظیمات ثبت گردید.',
                    ),
                onError: () =>
                    setNotice(
                        'اتصال انبار انجام نشد؛ تعلق انبار به همین شعبه و نسخه تنظیمات را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function saveMenuItemRecipe(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const menuItemId = Number(recipeMenuItemId);
        if (!props.canManage || submitting || !menuItemId) return;
        if (recipeIsActive && recipeIngredients.length === 0) {
            setNotice('برای فعال‌کردن دستور ساخت حداقل یک ماده اولیه لازم است.');
            return;
        }
        setSubmitting(true);
        router.post(
            base + '/menu/items/' + menuItemId + '/recipe',
            {
                expected_revision: selectedRecipe?.revision ?? 0,
                is_active: recipeIsActive,
                ingredients: recipeIngredients,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRecipePreview(null);
                    setRecipePreviewError('');
                    setNotice(
                        'نسخه جدید دستور مواد به‌صورت تغییرناپذیر ثبت شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'نسخه دستور مواد ذخیره نشد؛ موجودی کالاها یا تعارض نسخه را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    async function previewRecipeAvailability() {
        const menuItemId = Number(recipeMenuItemId);
        const servings = Number(previewServings);

        if (!props.canManage || previewingRecipe || !menuItemId) return;
        if (
            !Number.isSafeInteger(servings) ||
            servings < 1 ||
            servings > 10000
        ) {
            setRecipePreviewError(
                'تعداد پرس باید عدد صحیح بین ۱ تا ۱۰۰۰۰ باشد.',
            );
            setRecipePreview(null);
            return;
        }
        if (!props.restaurantInventory.warehouseId) {
            setRecipePreviewError('ابتدا انبار فعال همین شعبه را متصل کنید.');
            setRecipePreview(null);
            return;
        }

        setPreviewingRecipe(true);
        setRecipePreview(null);
        setRecipePreviewError('');

        try {
            const response = await fetch(
                base +
                    '/menu/items/' +
                    menuItemId +
                    '/recipe/preview?servings=' +
                    encodeURIComponent(String(servings)),
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            );
            const payload = (await response.json()) as
                | RecipeAvailabilityPreview
                | {
                      message?: string;
                      errors?: Record<string, string[]>;
                  };

            if (!response.ok) {
                const errorPayload = payload as {
                    message?: string;
                    errors?: Record<string, string[]>;
                };
                const firstValidationError = Object.values(
                    errorPayload.errors ?? {},
                )[0]?.[0];
                throw new Error(
                    firstValidationError ??
                        errorPayload.message ??
                        'پیش‌نمایش موجودی از سرور دریافت نشد.',
                );
            }

            setRecipePreview(payload as RecipeAvailabilityPreview);
        } catch (error) {
            setRecipePreviewError(
                error instanceof Error
                    ? error.message
                    : 'ارتباط با سرور برای پیش‌نمایش موجودی برقرار نشد.',
            );
        } finally {
            setPreviewingRecipe(false);
        }
    }

    function addOrderLine() {
        if (!orderMenuItem) {
            setNotice('یک قلم فعال از منو انتخاب کنید.');
            return;
        }
        if (
            orderLines.some((line) => line.menuItemId === Number(orderMenuItem))
        ) {
            setNotice(
                'این قلم قبلاً به سفارش اضافه شده است؛ تعداد یا افزودنی همان ردیف را تنظیم کنید.',
            );
            return;
        }
        const invalidGroup = selectedModifierGroups.find((group) => {
            const count = selectedModifierIds.filter(
                (id) =>
                    modifiers.find((modifier) => modifier.id === id)
                        ?.group_id === group.id,
            ).length;
            return count < group.min_selections || count > group.max_selections;
        });
        if (invalidGroup) {
            setNotice(
                'تعداد افزودنی‌های گروه «' +
                    invalidGroup.name +
                    '» باید بین ' +
                    invalidGroup.min_selections +
                    ' و ' +
                    invalidGroup.max_selections +
                    ' باشد.',
            );
            return;
        }
        setOrderLines((current) => [
            ...current,
            {
                key: requestKey(),
                menuItemId: Number(orderMenuItem),
                quantity: Number(quantity),
                modifierIds: [...selectedModifierIds],
            },
        ]);
        setOrderMenuItem('');
        setQuantity('1');
        setSelectedModifierIds([]);
        setNotice('قلم به سفارش اضافه شد.');
    }

    function createOrder(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (orderLines.length === 0) {
            setNotice('ابتدا حداقل یک قلم به سفارش اضافه کنید.');
            return;
        }
        if (channel === 'dine_in' && !orderTable) {
            setNotice('برای سفارش سالن، میز آزاد یا رزرو حاضر انتخاب کنید.');
            return;
        }
        post(
            '/orders',
            {
                channel,
                table_id: channel === 'dine_in' ? Number(orderTable) : null,
                reservation_id:
                    channel === 'dine_in' && orderReservation
                        ? Number(orderReservation)
                        : null,
                notes: orderNotes,
                idempotency_key: requestKey(),
                items: orderLines.map((line) => ({
                    menu_item_id: line.menuItemId,
                    quantity: line.quantity,
                    notes: '',
                    modifier_ids: line.modifierIds,
                })),
            },
            'سفارش پس از تأیید سرور ثبت شد.',
            () => {
                setOrderTable('');
                setOrderReservation('');
                setOrderLines([]);
                setOrderMenuItem('');
                setSelectedModifierIds([]);
                setQuantity('1');
                setOrderNotes('');
            },
        );
    }

    function toggleConfiguration(
        subjectType: 'menu_category' | 'modifier_group' | 'modifier',
        subjectId: number,
        revision: number,
        nextState: 'active' | 'inactive' | 'available' | 'unavailable',
        successMessage: string,
    ) {
        if (!props.canManage || submitting) return;
        setSubmitting(true);
        router.patch(
            base + '/menu/state',
            {
                subject_type: subjectType,
                subject_id: subjectId,
                expected_revision: revision,
                next_state: nextState,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => setNotice(successMessage),
                onError: () =>
                    setNotice(
                        'تغییر پیکربندی منو رد شد؛ نسخه فعلی یا وابستگی‌های آن را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function toggleMenuItem(item: MenuItem) {
        if (!props.canManage || submitting) return;
        setSubmitting(true);
        router.patch(
            base + '/menu/state',
            {
                subject_type: 'menu_item',
                subject_id: item.id,
                expected_revision: item.revision,
                next_state: item.is_available ? 'unavailable' : 'available',
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => setNotice('وضعیت قلم منو به‌روزرسانی شد.'),
                onError: () =>
                    setNotice(
                        'تغییر وضعیت قلم رد شد؛ نسخه قلم یا وضعیت دسته‌بندی را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function toggleTableStatus(table: DiningTable) {
        if (
            !props.canManage ||
            submitting ||
            !['available', 'out_of_service'].includes(table.status)
        )
            return;
        const reason = (tableReasons[table.id] ?? '').trim();
        if (table.status === 'available' && !reason) {
            setNotice('برای خارج‌کردن میز از سرویس، دلیل را وارد کنید.');
            return;
        }
        setSubmitting(true);
        router.patch(
            base + '/dining/tables/' + table.id + '/status',
            {
                expected_revision: table.revision,
                next_status:
                    table.status === 'available'
                        ? 'out_of_service'
                        : 'available',
                reason: reason || null,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'وضعیت عملیاتی میز ثبت شد و دلیل تغییر در تاریخچه نگهداری شد.',
                    );
                    setTableReasons((current) => ({
                        ...current,
                        [table.id]: '',
                    }));
                },
                onError: () =>
                    setNotice(
                        'تغییر وضعیت میز رد شد؛ ممکن است رزرو یا سفارش فعالی داشته باشد.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function settleOrder(order: RestaurantOrder) {
        if (!props.canSettle) {
            setNotice('برای تسویه سفارش، مجوز مدیریت مالی لازم است.');
            return;
        }

        const accountId = settlementAccounts[order.id] ?? '';
        const categoryId = settlementCategories[order.id] ?? '';
        if (!accountId || !categoryId || submitting) {
            setNotice('حساب دریافت وجه و دسته درآمد را انتخاب کنید.');
            return;
        }

        setSubmitting(true);
        router.post(
            base + '/orders/' + order.id + '/settlement',
            {
                financial_account_id: Number(accountId),
                category_id: Number(categoryId),
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice(
                        'تسویه کامل سفارش و ثبت درآمد در دفترکل انجام شد.',
                    ),
                onError: () =>
                    setNotice(
                        'تسویه انجام نشد؛ وضعیت سفارش، حساب مالی و دسترسی را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function startBillDraft(order: RestaurantOrder) {
        if (
            !props.canSettle ||
            order.status !== 'completed' ||
            order.settlement ||
            order.bills.length > 0
        )
            return;
        setBillDrafts((current) => {
            if (current[order.id]) return current;
            const quantities = Object.fromEntries(
                order.items.map((item) => [item.id, String(item.quantity)]),
            );
            return {
                ...current,
                [order.id]: [
                    {
                        key: requestKey(),
                        label: 'فاکتور ۱',
                        discountType: 'none',
                        discountValue: '0',
                        taxRate: '0',
                        quantities,
                    },
                ],
            };
        });
    }

    function addBillDraft(order: RestaurantOrder) {
        setBillDrafts((current) => ({
            ...current,
            [order.id]: [
                ...(current[order.id] ?? []),
                {
                    key: requestKey(),
                    label: 'فاکتور ' + ((current[order.id]?.length ?? 0) + 1),
                    discountType: 'none',
                    discountValue: '0',
                    taxRate: '0',
                    quantities: {},
                },
            ],
        }));
    }

    function updateBillDraft(
        orderId: number,
        draftKey: string,
        patch: Partial<BillDraft>,
    ) {
        setBillDrafts((current) => ({
            ...current,
            [orderId]: (current[orderId] ?? []).map((draft) =>
                draft.key === draftKey ? { ...draft, ...patch } : draft,
            ),
        }));
    }

    function updateBillQuantity(
        orderId: number,
        draftKey: string,
        itemId: number,
        value: string,
    ) {
        setBillDrafts((current) => ({
            ...current,
            [orderId]: (current[orderId] ?? []).map((draft) =>
                draft.key === draftKey
                    ? {
                          ...draft,
                          quantities: { ...draft.quantities, [itemId]: value },
                      }
                    : draft,
            ),
        }));
    }

    function billAllocationComplete(order: RestaurantOrder): boolean {
        const drafts = billDrafts[order.id] ?? [];
        if (drafts.length === 0) return false;

        return (
            order.items.every((item) => {
                const allocated = sumDecimalAmounts(
                    drafts.map((draft) => draft.quantities[item.id] || '0'),
                );

                return (
                    allocated !== null &&
                    compareDecimalAmounts(allocated, String(item.quantity)) ===
                        0
                );
            }) &&
            drafts.every((draft) =>
                Object.values(draft.quantities).some(
                    (quantity) => compareDecimalAmounts(quantity, '0') === 1,
                ),
            )
        );
    }

    function createBills(order: RestaurantOrder) {
        const drafts = billDrafts[order.id] ?? [];
        if (!props.canSettle || submitting || !billAllocationComplete(order)) {
            setNotice(
                'تعداد هر قلم باید دقیقاً و بدون کمبود یا اضافه بین فاکتورها تقسیم شود.',
            );
            return;
        }

        const bills = drafts.map((draft) => ({
            label: draft.label,
            discount_type: draft.discountType,
            discount_value:
                draft.discountType === 'none'
                    ? '0'
                    : draft.discountValue || '0',
            tax_rate: draft.taxRate || '0',
            items: Object.entries(draft.quantities)
                .filter(
                    ([, quantity]) =>
                        compareDecimalAmounts(quantity, '0') === 1,
                )
                .map(([orderItemId, quantity]) => ({
                    order_item_id: Number(orderItemId),
                    quantity,
                })),
        }));

        setSubmitting(true);
        router.post(
            base + '/orders/' + order.id + '/bills',
            {
                idempotency_key: requestKey(),
                bills,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'فاکتورهای تفکیکی صادر شدند؛ مبالغ و مالیات در هر فاکتور ثابت شده‌اند.',
                    );
                    setBillDrafts((current) => {
                        const next = { ...current };
                        delete next[order.id];
                        return next;
                    });
                },
                onError: () =>
                    setNotice(
                        'صدور فاکتور انجام نشد؛ تقسیم تعداد اقلام و مبالغ تخفیف را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function payBill(order: RestaurantOrder, bill: RestaurantBill) {
        if (!props.canSettle) {
            setNotice('برای ثبت پرداخت فاکتور، مجوز مدیریت مالی لازم است.');
            return;
        }

        const accountId = billPaymentAccounts[bill.id] ?? '';
        const categoryId = billPaymentCategories[bill.id] ?? '';
        const amount = billPaymentAmounts[bill.id] ?? '';

        if (!accountId || !categoryId || !amount || submitting) {
            setNotice(
                'مبلغ پرداخت، حساب دریافت وجه و دسته درآمد را مشخص کنید.',
            );
            return;
        }
        const amountComparedToZero = compareDecimalAmounts(amount, '0');
        const amountComparedToRemaining = compareDecimalAmounts(
            amount,
            bill.remainingAmount,
        );

        if (
            amountComparedToZero === null ||
            amountComparedToZero <= 0 ||
            amountComparedToRemaining === null ||
            amountComparedToRemaining > 0
        ) {
            setNotice(
                'مبلغ پرداخت باید معتبر، بیشتر از صفر و حداکثر برابر با مانده فاکتور باشد.',
            );
            return;
        }

        setSubmitting(true);
        router.post(
            base + '/orders/' + order.id + '/bills/' + bill.id + '/payments',
            {
                amount,
                financial_account_id: Number(accountId),
                category_id: Number(categoryId),
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice(
                        'پرداخت فاکتور ثبت شد و مانده آن از دفترکل به‌روزرسانی شد.',
                    );
                    setBillPaymentAmounts((current) => ({
                        ...current,
                        [bill.id]: '',
                    }));
                },
                onError: () =>
                    setNotice(
                        'پرداخت ثبت نشد؛ مانده فاکتور، حساب مالی و دسترسی را بررسی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function transition(order: RestaurantOrder, nextStatus: string) {
        const reason = cancelReason[order.id] ?? '';
        if (nextStatus === 'cancelled' && !reason.trim()) {
            setNotice('برای لغو سفارش، دلیل را وارد کنید.');
            return;
        }
        setSubmitting(true);
        router.patch(
            base + '/orders/' + order.id + '/status',
            {
                expected_revision: order.revision,
                expected_status: order.status,
                next_status: nextStatus,
                reason,
                idempotency_key: requestKey(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNotice('وضعیت سفارش پس از تأیید سرور به‌روزرسانی شد.');
                    setCancelReason((current) => ({
                        ...current,
                        [order.id]: '',
                    }));
                },
                onError: () =>
                    setNotice(
                        'تغییر وضعیت رد شد؛ ممکن است سفارش هم‌زمان تغییر کرده باشد. صفحه را تازه‌سازی کنید.',
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <>
            <Head title={pageTitle + ' | ' + workspace.name + ' | لنیا'} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--restaurant mx-auto max-w-7xl space-y-6 p-4 md:p-8 [&_input:focus-visible]:ring-2 [&_input:focus-visible]:ring-ring [&_input:focus-visible]:ring-offset-2 [&_input:focus-visible]:outline-none [&_select:focus-visible]:ring-2 [&_select:focus-visible]:ring-ring [&_select:focus-visible]:ring-offset-2 [&_select:focus-visible]:outline-none"
            >
                <PageContextHeader
                                    title={<>{pageTitle}</>}
                                    description={<>{workspace.name} · {branch.name} · ارز سازمان:{' '}
                                            {workspace.currency}</>}
                                    dataTourTarget="restaurant-overview"
                                    actions={<>
                <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            
                                            <Badge variant="outline">
                                                {props.canManage
                                                    ? 'متصل به سرور · دسترسی مدیریت'
                                                    : 'متصل به سرور · فقط مشاهده'}
                                            </Badge>
                                        </div>
                                        
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href="/dashboard">خانه Lenya</Link>
                                        </Button>
                                        <WorkspaceBranchSwitcher
                                            workspaceId={workspace.id}
                                            currentBranchId={branch.id}
                                            vertical="restaurant"
                                            branches={props.availableBranches}
                                        />
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={base + '/menu'}>منو</Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={base + '/floor'}>سالن و میزها</Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link href={base + '/billing'}>صورتحساب</Link>
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => router.reload()}
                                        >
                                            <RefreshCw className="size-4" /> تازه‌سازی اطلاعات
                                        </Button>
                                        <Button type="button" variant="outline" asChild>
                                            <Link href={base + '/reservations'}>
                                                رزرو میز و صف انتظار
                                            </Link>
                                        </Button>
                                        <Button type="button" variant="outline" asChild>
                                            <Link href={base + '/orders'}>
                                                صف آشپزخانه (KDS)
                                            </Link>
                                        </Button>
                                    </div>
                </>}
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
                {errors.length > 0 && (
                    <div
                        role="alert"
                        className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                    >
                        {errors.map((error, index) => (
                            <p key={index}>{error}</p>
                        ))}
                    </div>
                )}

                <section
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    aria-label="خلاصه عملکرد رستوران"
                    data-lenya-tour-target="restaurant-metrics"
                >
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                اقلام فعال منو
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {availableItems.length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                میزهای آزاد
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {availableTables.length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                سفارش‌های باز
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {orders
                                    .filter(
                                        (order) =>
                                            ![
                                                'completed',
                                                'cancelled',
                                            ].includes(order.status),
                                    )
                                    .length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-sm text-muted-foreground">
                                سفارش‌های تکمیل‌شده
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {orders
                                    .filter(
                                        (order) => order.status === 'completed',
                                    )
                                    .length.toLocaleString('fa-IR')}
                            </p>
                        </CardContent>
                    </Card>
                </section>

                <section
                    className="grid gap-4 xl:grid-cols-2"
                    aria-label="گردش‌های اصلی رستوران"
                    data-lenya-tour-target="restaurant-workflows"
                >
                    {(pageMode === 'all' || pageMode === 'menu') && (
                        <Card data-lenya-tour-target="restaurant-menu-content">
                            <CardHeader>
                                <CardTitle>منوی شعبه و دسته‌بندی‌ها</CardTitle>
                                <CardDescription>
                                    اطلاعات از پایگاه داده Workspace دریافت
                                    می‌شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <form
                                    className="flex flex-wrap gap-2"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        if (!categoryName.trim()) return;
                                        post(
                                            '/menu/categories',
                                            { name: categoryName.trim() },
                                            'دسته منو ثبت شد.',
                                            () => setCategoryName(''),
                                        );
                                    }}
                                >
                                    <input
                                        aria-label="نام دسته منو"
                                        required
                                        maxLength={120}
                                        value={categoryName}
                                        onChange={(event) =>
                                            setCategoryName(event.target.value)
                                        }
                                        placeholder="نام دسته جدید"
                                        className="h-11 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm"
                                    />
                                    <Button
                                        type="submit"
                                        disabled={
                                            submitting || !props.canManage
                                        }
                                    >
                                        <Plus className="size-4" /> افزودن دسته
                                    </Button>
                                </form>
                                <div className="space-y-2">
                                    {menuCategories.map((category) => {
                                        const history = configurationHistory(
                                            'menu_category',
                                            category.id,
                                        );
                                        return (
                                            <div
                                                key={category.id}
                                                className="space-y-2 rounded-lg border p-3 text-sm"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="font-medium">
                                                        {category.name}
                                                    </span>
                                                    <div className="flex items-center gap-2">
                                                        <Badge
                                                            variant={
                                                                category.status ===
                                                                'active'
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {category.status ===
                                                            'active'
                                                                ? 'فعال'
                                                                : 'غیرفعال'}
                                                        </Badge>
                                                        {props.canManage && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={
                                                                    submitting
                                                                }
                                                                onClick={() =>
                                                                    toggleConfiguration(
                                                                        'menu_category',
                                                                        category.id,
                                                                        category.revision,
                                                                        category.status ===
                                                                            'active'
                                                                            ? 'inactive'
                                                                            : 'active',
                                                                        'وضعیت دسته منو تغییر کرد.',
                                                                    )
                                                                }
                                                            >
                                                                {category.status ===
                                                                'active'
                                                                    ? 'غیرفعال‌سازی'
                                                                    : 'فعال‌سازی'}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </div>
                                                {history.length > 0 && (
                                                    <details className="text-xs">
                                                        <summary className="cursor-pointer text-muted-foreground">
                                                            تاریخچه تغییر وضعیت
                                                            ({history.length})
                                                        </summary>
                                                        <ol className="mt-2 space-y-1 border-r pr-3">
                                                            {history.map(
                                                                (event) => (
                                                                    <li
                                                                        key={
                                                                            event.id
                                                                        }
                                                                    >
                                                                        {configurationStateLabel(
                                                                            event.fromState,
                                                                        )}{' '}
                                                                        ←{' '}
                                                                        {configurationStateLabel(
                                                                            event.toState,
                                                                        )}{' '}
                                                                        ·{' '}
                                                                        {new Date(
                                                                            event.occurredAt,
                                                                        ).toLocaleString(
                                                                            'fa-IR',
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
                                        );
                                    })}
                                </div>
                                <form
                                    className="grid gap-2 sm:grid-cols-2"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        if (!itemCategory) return;
                                        post(
                                            '/menu/items',
                                            {
                                                category_id:
                                                    Number(itemCategory),
                                                name: itemName,
                                                price: itemPrice,
                                            },
                                            'قلم منو ثبت شد.',
                                            () => {
                                                setItemName('');
                                                setItemPrice('');
                                            },
                                        );
                                    }}
                                >
                                    <input
                                        aria-label="نام قلم منو"
                                        required
                                        maxLength={160}
                                        value={itemName}
                                        onChange={(event) =>
                                            setItemName(event.target.value)
                                        }
                                        placeholder="نام قلم منو"
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    />
                                    <select
                                        aria-label="دسته قلم"
                                        required
                                        value={itemCategory}
                                        onChange={(event) =>
                                            setItemCategory(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">انتخاب دسته</option>
                                        {activeCategories.map((category) => (
                                            <option
                                                key={category.id}
                                                value={category.id}
                                            >
                                                {category.name}
                                            </option>
                                        ))}
                                    </select>
                                    <label className="grid gap-1 text-sm sm:col-span-2">
                                        <span>
                                            قیمت پایه ({workspace.currency})
                                        </span>
                                        <MoneyInput
                                            aria-label="قیمت پایه"
                                            required
                                            value={itemPrice}
                                            onValueChange={setItemPrice}
                                            currency={workspace.currency}
                                            placeholder="مبلغ مصوب منو"
                                        />
                                    </label>
                                    <Button
                                        type="submit"
                                        disabled={
                                            submitting ||
                                            !props.canManage ||
                                            activeCategories.length === 0
                                        }
                                        className="sm:col-span-2"
                                    >
                                        ثبت قلم منو
                                    </Button>
                                </form>
                                <div className="divide-y rounded-lg border">
                                    {menuItems.length === 0 ? (
                                        <p className="p-4 text-sm text-muted-foreground">
                                            هنوز قلمی در منو ثبت نشده است.
                                        </p>
                                    ) : (
                                        menuItems.map((item) => (
                                            <div
                                                key={item.id}
                                                className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                                            >
                                                <div>
                                                    <p className="font-medium">
                                                        {item.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {menuCategories.find(
                                                            (category) =>
                                                                category.id ===
                                                                item.category_id,
                                                        )?.name ?? 'بدون دسته'}
                                                        {item.category_status !==
                                                        'active'
                                                            ? ' · دسته غیرفعال'
                                                            : ''}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <div className="text-left">
                                                        <p className="font-medium tabular-nums">
                                                            {money(
                                                                item.price,
                                                                item.currency,
                                                            )}
                                                        </p>
                                                        <Badge
                                                            variant={
                                                                item.is_available
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {item.is_available
                                                                ? 'موجود'
                                                                : 'ناموجود'}
                                                        </Badge>
                                                    </div>
                                                    {props.canManage && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting ||
                                                                (!item.is_available &&
                                                                    item.category_status !==
                                                                        'active')
                                                            }
                                                            onClick={() =>
                                                                toggleMenuItem(
                                                                    item,
                                                                )
                                                            }
                                                        >
                                                            {item.is_available
                                                                ? 'ناموجود کردن'
                                                                : 'فعال‌سازی'}
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {(pageMode === 'all' || pageMode === 'floor') && (
                        <Card data-lenya-tour-target="restaurant-floor-workspace">
                            <CardHeader>
                                <CardTitle>سالن و میزها</CardTitle>
                                <CardDescription>
                                    وضعیت میز با رزرو و سفارش باز محافظت می‌شود؛
                                    پس از تسویه موفق، میز به‌صورت خودکار آزاد
                                    می‌شود.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <form
                                    className="flex flex-wrap gap-2"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        post(
                                            '/dining/areas',
                                            { name: areaName },
                                            'سالن ثبت شد.',
                                            () => setAreaName(''),
                                        );
                                    }}
                                >
                                    <input
                                        aria-label="نام سالن"
                                        required
                                        maxLength={120}
                                        value={areaName}
                                        onChange={(event) =>
                                            setAreaName(event.target.value)
                                        }
                                        placeholder="نام سالن یا زون"
                                        className="h-11 min-w-0 flex-1 rounded-md border bg-background px-3 text-sm"
                                    />
                                    <Button
                                        type="submit"
                                        disabled={
                                            submitting || !props.canManage
                                        }
                                    >
                                        <Plus className="size-4" /> افزودن سالن
                                    </Button>
                                </form>
                                <form
                                    className="grid gap-2 sm:grid-cols-3"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        post(
                                            '/dining/tables',
                                            {
                                                area_id: Number(tableArea),
                                                table_number: tableNumber,
                                                capacity: Number(tableCapacity),
                                            },
                                            'میز ثبت شد.',
                                            () => {
                                                setTableNumber('');
                                                setTableCapacity('2');
                                            },
                                        );
                                    }}
                                >
                                    <select
                                        aria-label="سالن میز"
                                        required
                                        value={tableArea}
                                        onChange={(event) =>
                                            setTableArea(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">سالن</option>
                                        {areas.map((area) => (
                                            <option
                                                key={area.id}
                                                value={area.id}
                                            >
                                                {area.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        aria-label="شماره میز"
                                        required
                                        maxLength={32}
                                        value={tableNumber}
                                        onChange={(event) =>
                                            setTableNumber(event.target.value)
                                        }
                                        placeholder="شماره میز"
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    />
                                    <input
                                        aria-label="ظرفیت میز"
                                        required
                                        type="number"
                                        min={1}
                                        max={100}
                                        value={tableCapacity}
                                        onChange={(event) =>
                                            setTableCapacity(event.target.value)
                                        }
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    />
                                    <Button
                                        type="submit"
                                        disabled={
                                            submitting ||
                                            !props.canManage ||
                                            areas.length === 0
                                        }
                                        className="sm:col-span-3"
                                    >
                                        ثبت میز
                                    </Button>
                                </form>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {tables.length === 0 ? (
                                        <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground sm:col-span-2">
                                            برای این شعبه میزی ثبت نشده است.
                                        </p>
                                    ) : (
                                        tables.map((table) => {
                                            const history =
                                                configurationHistory(
                                                    'dining_table',
                                                    table.id,
                                                );
                                            return (
                                                <div
                                                    key={table.id}
                                                    className="space-y-2 rounded-lg border p-3"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            <p className="font-medium">
                                                                میز{' '}
                                                                {
                                                                    table.table_number
                                                                }
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {areas.find(
                                                                    (area) =>
                                                                        area.id ===
                                                                        table.area_id,
                                                                )?.name ??
                                                                    'سالن'}{' '}
                                                                · ظرفیت{' '}
                                                                {table.capacity}
                                                            </p>
                                                        </div>
                                                        <div className="flex items-center gap-2">
                                                            <Badge variant="outline">
                                                                {tableStatus[
                                                                    table.status
                                                                ] ??
                                                                    table.status}
                                                            </Badge>
                                                        </div>
                                                    </div>
                                                    {props.canManage &&
                                                        [
                                                            'available',
                                                            'out_of_service',
                                                        ].includes(
                                                            table.status,
                                                        ) && (
                                                            <div className="flex min-w-[14rem] items-center gap-2">
                                                                <input
                                                                    maxLength={
                                                                        500
                                                                    }
                                                                    aria-label={
                                                                        'دلیل خارج‌کردن میز ' +
                                                                        table.table_number +
                                                                        ' از سرویس'
                                                                    }
                                                                    value={
                                                                        tableReasons[
                                                                            table
                                                                                .id
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setTableReasons(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [table.id]:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            }),
                                                                        )
                                                                    }
                                                                    placeholder={
                                                                        table.status ===
                                                                        'available'
                                                                            ? 'دلیل خارج‌کردن از سرویس'
                                                                            : 'یادداشت بازگشت (اختیاری)'
                                                                    }
                                                                    className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-xs"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    disabled={
                                                                        submitting ||
                                                                        (table.status ===
                                                                            'available' &&
                                                                            !(
                                                                                tableReasons[
                                                                                    table
                                                                                        .id
                                                                                ] ??
                                                                                ''
                                                                            ).trim())
                                                                    }
                                                                    onClick={() =>
                                                                        toggleTableStatus(
                                                                            table,
                                                                        )
                                                                    }
                                                                >
                                                                    {table.status ===
                                                                    'available'
                                                                        ? 'خارج از سرویس'
                                                                        : 'بازگردانی میز'}
                                                                </Button>
                                                            </div>
                                                        )}
                                                    {history.length > 0 && (
                                                        <details className="text-xs">
                                                            <summary className="cursor-pointer text-muted-foreground">
                                                                تاریخچه میز (
                                                                {history.length}
                                                                )
                                                            </summary>
                                                            <ol className="mt-2 space-y-1 border-r pr-3">
                                                                {history.map(
                                                                    (event) => (
                                                                        <li
                                                                            key={
                                                                                event.id
                                                                            }
                                                                        >
                                                                            {configurationStateLabel(
                                                                                event.fromState,
                                                                            )}{' '}
                                                                            ←{' '}
                                                                            {configurationStateLabel(
                                                                                event.toState,
                                                                            )}{' '}
                                                                            ·{' '}
                                                                            {new Date(
                                                                                event.occurredAt,
                                                                            ).toLocaleString(
                                                                                'fa-IR',
                                                                            )}{' '}
                                                                            ·{' '}
                                                                            {event.actorName ??
                                                                                'کاربر'}
                                                                            {event.reason
                                                                                ? ' · ' +
                                                                                  event.reason
                                                                                : ''}
                                                                        </li>
                                                                    ),
                                                                )}
                                                            </ol>
                                                        </details>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </section>

                {(pageMode === 'all' || pageMode === 'menu') && (
                    <Card>
                        <CardHeader>
                            <CardTitle>انبار مواد اولیه و دستور ساخت</CardTitle>
                            <CardDescription>
                                موجودی مواد از انبار مشترک شعبه خوانده می‌شود؛ هر
                                ذخیره دستور ساخت نسخه مستقل و تاریخچه
                                غیرقابل‌ویرایش دارد.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            {!props.restaurantInventory.canManage && (
                                <p
                                    role="status"
                                    className="rounded-lg border bg-muted/40 p-3 text-sm"
                                >
                                    برای مدیریت اتصال انبار و دستور مواد، دسترسی
                                    مدیریت رستوران لازم است.
                                </p>
                            )}
                            <form
                                onSubmit={saveInventoryWarehouse}
                                className="grid gap-2 sm:grid-cols-[1fr_auto]"
                            >
                                <label className="grid gap-1 text-sm">
                                    <span>انبار فعال همین شعبه</span>
                                    <select
                                        aria-label="انبار مواد اولیه شعبه"
                                        required
                                        value={inventoryWarehouseId}
                                        disabled={
                                            !props.canManage ||
                                            submitting ||
                                            props.restaurantInventory.warehouses
                                                .length === 0
                                        }
                                        onChange={(event) =>
                                            setInventoryWarehouseId(
                                                event.target.value,
                                            )
                                        }
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">انتخاب انبار</option>
                                        {props.restaurantInventory.warehouses.map(
                                            (warehouse) => (
                                                <option
                                                    key={warehouse.id}
                                                    value={warehouse.id}
                                                >
                                                    {warehouse.name} ·{' '}
                                                    {warehouse.code}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </label>
                                <Button
                                    type="submit"
                                    disabled={
                                        !props.canManage ||
                                        submitting ||
                                        !inventoryWarehouseId ||
                                        props.restaurantInventory.warehouses
                                            .length === 0
                                    }
                                    className="self-end"
                                >
                                    اتصال انبار
                                </Button>
                            </form>
                            {props.restaurantInventory.warehouses.length ===
                                0 && (
                                <p className="text-sm text-muted-foreground">
                                    برای این شعبه انبار فعالی وجود ندارد. ابتدا
                                    از بخش عملیات مشترک یک انبار بسازید و آن را
                                    به همین شعبه متصل کنید.
                                </p>
                            )}
                            {props.restaurantInventory.warehouseId !== null && (
                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-sm font-semibold">
                                            موجودی آزاد انبار متصل
                                        </p>
                                        <Badge variant="outline">
                                            نسخه تنظیمات{' '}
                                            {
                                                props.restaurantInventory
                                                    .settingRevision
                                            }
                                        </Badge>
                                    </div>
                                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        {props.restaurantInventory.products
                                            .length === 0 ? (
                                            <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground sm:col-span-2 xl:col-span-3">
                                                کالای قابل ردیابی در این
                                                Workspace ثبت نشده است.
                                            </p>
                                        ) : (
                                            props.restaurantInventory.products.map(
                                                (product) => (
                                                    <div
                                                        key={product.id}
                                                        className="flex items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                                    >
                                                        <div className="min-w-0">
                                                            <p className="truncate font-medium">
                                                                {product.name}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {product.sku} ·{' '}
                                                                {product.unit}
                                                            </p>
                                                        </div>
                                                        <div className="shrink-0 text-left tabular-nums">
                                                            <p className="font-semibold">
                                                                {
                                                                    product.availableQuantity
                                                                }
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                موجودی آزاد
                                                            </p>
                                                        </div>
                                                    </div>
                                                ),
                                            )
                                        )}
                                    </div>
                                </div>
                            )}
                            <div className="space-y-3 rounded-lg border p-3">
                                <div>
                                    <h3 className="font-semibold">
                                        دستور مواد هر قلم منو
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        مقدار مصرف برای یک واحد از غذا ثبت می‌شود
                                        و هنگام سفارش در تعداد سفارش ضرب خواهد
                                        شد.
                                    </p>
                                </div>
                                <form
                                    onSubmit={saveMenuItemRecipe}
                                    className="space-y-3"
                                >
                                    <label className="grid gap-1 text-sm">
                                        <span>قلم منو</span>
                                        <select
                                            aria-label="قلم منو برای دستور مواد"
                                            required
                                            value={recipeMenuItemId}
                                            disabled={
                                                !props.canManage ||
                                                submitting ||
                                                menuItems.length === 0
                                            }
                                            onChange={(event) =>
                                                selectRecipeMenuItem(
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="">انتخاب غذا</option>
                                            {menuItems.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <div className="grid gap-2 sm:grid-cols-[1fr_9rem_auto]">
                                        <label className="grid gap-1 text-sm">
                                            <span>ماده اولیه</span>
                                            <select
                                                aria-label="ماده اولیه دستور ساخت"
                                                value={recipeProductId}
                                                disabled={
                                                    !props.canManage ||
                                                    submitting ||
                                                    props.restaurantInventory
                                                        .products.length === 0
                                                }
                                                onChange={(event) =>
                                                    setRecipeProductId(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                            >
                                                <option value="">
                                                    انتخاب کالا
                                                </option>
                                                {props.restaurantInventory.products.map(
                                                    (product) => (
                                                        <option
                                                            key={product.id}
                                                            value={product.id}
                                                        >
                                                            {product.name} ·{' '}
                                                            {product.unit}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            <span>مقدار برای هر پرس</span>
                                            <input
                                                aria-label="مقدار ماده اولیه برای هر پرس"
                                                required
                                                inputMode="decimal"
                                                min="0.0001"
                                                step="0.0001"
                                                value={recipeQuantity}
                                                disabled={
                                                    !props.canManage ||
                                                    submitting
                                                }
                                                onChange={(event) =>
                                                    setRecipeQuantity(
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                            />
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={
                                                !props.canManage ||
                                                submitting ||
                                                !recipeProductId
                                            }
                                            onClick={addRecipeIngredient}
                                            className="self-end"
                                        >
                                            <Plus className="size-4" /> افزودن
                                            ماده
                                        </Button>
                                    </div>
                                    <div className="space-y-2">
                                        {recipeIngredients.length === 0 ? (
                                            <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                                                هنوز ماده‌ای به دستور ساخت اضافه
                                                نشده است.
                                            </p>
                                        ) : (
                                            recipeIngredients.map(
                                                (ingredient) => {
                                                    const product =
                                                        props.restaurantInventory.products.find(
                                                            (candidate) =>
                                                                candidate.id ===
                                                                ingredient.product_id,
                                                        );
                                                    return (
                                                        <div
                                                            key={
                                                                ingredient.product_id
                                                            }
                                                            className="flex items-center justify-between gap-3 rounded-lg bg-muted/30 p-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium">
                                                                    {product?.name ??
                                                                        'کالا #' +
                                                                            ingredient.product_id}
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    {
                                                                        ingredient.quantity_per_serving
                                                                    }{' '}
                                                                    {product?.unit ??
                                                                        ''}{' '}
                                                                    برای هر پرس
                                                                </p>
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                disabled={
                                                                    !props.canManage ||
                                                                    submitting
                                                                }
                                                                onClick={() =>
                                                                    setRecipeIngredients(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.filter(
                                                                                (
                                                                                    entry,
                                                                                ) =>
                                                                                    entry.product_id !==
                                                                                    ingredient.product_id,
                                                                            ),
                                                                    )
                                                                }
                                                            >
                                                                حذف
                                                            </Button>
                                                        </div>
                                                    );
                                                },
                                            )
                                        )}
                                    </div>
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={recipeIsActive}
                                            disabled={
                                                !props.canManage || submitting
                                            }
                                            onChange={(event) =>
                                                setRecipeIsActive(
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        استفاده از این نسخه دستور ساخت در
                                        سفارش‌های جدید
                                    </label>
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-xs text-muted-foreground">
                                            نسخه فعلی:{' '}
                                            {selectedRecipe?.revision ?? 0} ·
                                            نسخه بعدی:{' '}
                                            {(selectedRecipe?.revision ?? 0) +
                                                1}
                                        </p>
                                        <Button
                                            type="submit"
                                            disabled={
                                                !props.canManage ||
                                                submitting ||
                                                !recipeMenuItemId ||
                                                (recipeIsActive &&
                                                    recipeIngredients.length ===
                                                        0)
                                            }
                                        >
                                            ثبت نسخه جدید دستور مواد
                                        </Button>
                                    </div>
                                </form>
                                <section
                                    className="space-y-3 rounded-lg border p-3"
                                    aria-live="polite"
                                >
                                    <div className="grid gap-3 sm:grid-cols-[minmax(8rem,12rem)_auto] sm:items-end">
                                        <label className="grid gap-1 text-sm">
                                            <span>تعداد پرس برای پیش‌نمایش</span>
                                            <input
                                                type="number"
                                                min="1"
                                                max="10000"
                                                step="1"
                                                inputMode="numeric"
                                                value={previewServings}
                                                disabled={previewingRecipe}
                                                onChange={(event) => {
                                                    setPreviewServings(
                                                        event.target.value,
                                                    );
                                                    setRecipePreview(null);
                                                    setRecipePreviewError('');
                                                }}
                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                            />
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={
                                                !props.canManage ||
                                                previewingRecipe ||
                                                !recipeMenuItemId ||
                                                !selectedRecipe?.isActive ||
                                                props.restaurantInventory
                                                    .warehouseId === null
                                            }
                                            onClick={previewRecipeAvailability}
                                        >
                                            {previewingRecipe
                                                ? 'در حال بررسی موجودی...'
                                                : 'پیش‌نمایش مواد و موجودی'}
                                        </Button>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        این بررسی فقط‌خواندنی است و هیچ رزروی ثبت
                                        نمی‌کند؛ نتیجه بر اساس آخرین نسخه فعال
                                        ذخیره‌شده دستور مواد و موجودی آزاد همین
                                        شعبه است.
                                    </p>
                                    {recipePreviewError && (
                                        <p
                                            role="alert"
                                            className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                                        >
                                            {recipePreviewError}
                                        </p>
                                    )}
                                    {recipePreview && (
                                        <div className="space-y-3 rounded-lg bg-muted/30 p-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p className="font-semibold">
                                                        {
                                                            recipePreview.menuItemName
                                                        }
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        نسخه{' '}
                                                        {
                                                            recipePreview.recipeRevision
                                                        }
                                                        {' · '}
                                                        {recipePreview.servings}
                                                        {' پرس · انبار '}
                                                        {
                                                            recipePreview.warehouseName
                                                        }
                                                    </p>
                                                </div>
                                                <Badge
                                                    variant={
                                                        recipePreview.canProduce
                                                            ? 'default'
                                                            : 'destructive'
                                                    }
                                                >
                                                    {recipePreview.canProduce
                                                        ? 'موجودی کافی است'
                                                        : 'موجودی کافی نیست'}
                                                </Badge>
                                            </div>
                                            <div className="space-y-2">
                                                {recipePreview.ingredients.map(
                                                    (ingredient) => (
                                                        <div
                                                            key={
                                                                ingredient.productId
                                                            }
                                                            className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-background p-3 text-sm"
                                                        >
                                                            <div>
                                                                <p className="font-medium">
                                                                    {
                                                                        ingredient.productName
                                                                    }
                                                                </p>
                                                                <p className="text-xs text-muted-foreground">
                                                                    موردنیاز:{' '}
                                                                    {
                                                                        ingredient.requiredQuantity
                                                                    }{' '}
                                                                    {
                                                                        ingredient.unit
                                                                    }
                                                                    {
                                                                        ' · موجودی آزاد: '
                                                                    }
                                                                    {
                                                                        ingredient.availableQuantity
                                                                    }{' '}
                                                                    {
                                                                        ingredient.unit
                                                                    }
                                                                </p>
                                                            </div>
                                                            <div className="text-left">
                                                                <Badge
                                                                    variant={
                                                                        ingredient.sufficient
                                                                            ? 'outline'
                                                                            : 'destructive'
                                                                    }
                                                                >
                                                                    {ingredient.sufficient
                                                                        ? 'کافی'
                                                                        : 'کسری ' +
                                                                          ingredient.shortfallQuantity +
                                                                          ' ' +
                                                                          ingredient.unit}
                                                                </Badge>
                                                            </div>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                            <p
                                                role="status"
                                                className="text-xs text-muted-foreground"
                                            >
                                                {recipePreview.previewOnly
                                                    ? 'این نتیجه رزرو موجودی نیست؛ موجودی نهایی هنگام ثبت سفارش دوباره در سرور کنترل و به‌صورت اتمیک رزرو می‌شود.'
                                                    : ''}
                                            </p>
                                        </div>
                                    )}
                                </section>
                                {props.restaurantInventory.recipes.length >
                                    0 && (
                                    <div className="space-y-2 border-t pt-3">
                                        <h4 className="text-sm font-semibold">
                                            نسخه‌های فعال فعلی منو
                                        </h4>
                                        {props.restaurantInventory.recipes.map(
                                            (recipe) => {
                                                const item = menuItems.find(
                                                    (candidate) =>
                                                        candidate.id ===
                                                        recipe.menuItemId,
                                                );
                                                return (
                                                    <div
                                                        key={recipe.menuItemId}
                                                        className="rounded-lg border p-3 text-sm"
                                                    >
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <span className="font-medium">
                                                                {item?.name ??
                                                                    'قلم #' +
                                                                        recipe.menuItemId}{' '}
                                                                · نسخه{' '}
                                                                {
                                                                    recipe.revision
                                                                }
                                                            </span>
                                                            <Badge
                                                                variant={
                                                                    recipe.isActive
                                                                        ? 'secondary'
                                                                        : 'outline'
                                                                }
                                                            >
                                                                {recipe.isActive
                                                                    ? 'فعال'
                                                                    : 'غیرفعال'}
                                                            </Badge>
                                                        </div>
                                                        <p className="mt-2 text-xs text-muted-foreground">
                                                            {recipe.ingredients
                                                                .map(
                                                                    (
                                                                        ingredient,
                                                                    ) =>
                                                                        ingredient.productName +
                                                                        ' ' +
                                                                        ingredient.quantityPerServing +
                                                                        ' ' +
                                                                        ingredient.unit,
                                                                )
                                                                .join(' · ') ||
                                                                'بدون ماده اولیه'}
                                                        </p>
                                                    </div>
                                                );
                                            },
                                        )}
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {(pageMode === 'all' || pageMode === 'menu') && (
                    <Card>
                        <CardHeader>
                            <CardTitle>گروه‌های افزودنی و گزینه‌ها</CardTitle>
                            <CardDescription>
                                قواعد انتخاب توسط سرور اعتبارسنجی می‌شوند و
                                snapshot افزودنی‌ها در سفارش حفظ می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <form
                                className="grid gap-2 sm:grid-cols-4"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    post(
                                        '/menu/modifier-groups',
                                        {
                                            name: modifierGroupName,
                                            min_selections: Number(modifierMin),
                                            max_selections: Number(modifierMax),
                                        },
                                        'گروه افزودنی ثبت شد.',
                                        () => setModifierGroupName(''),
                                    );
                                }}
                            >
                                <input
                                    aria-label="نام گروه افزودنی"
                                    required
                                    maxLength={120}
                                    value={modifierGroupName}
                                    onChange={(event) =>
                                        setModifierGroupName(event.target.value)
                                    }
                                    placeholder="نام گروه"
                                    className="h-11 rounded-md border bg-background px-3 text-sm sm:col-span-2"
                                />
                                <input
                                    aria-label="حداقل انتخاب"
                                    type="number"
                                    min={0}
                                    max={20}
                                    required
                                    value={modifierMin}
                                    onChange={(event) =>
                                        setModifierMin(event.target.value)
                                    }
                                    placeholder="حداقل"
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                />
                                <input
                                    aria-label="حداکثر انتخاب"
                                    type="number"
                                    min={1}
                                    max={20}
                                    required
                                    value={modifierMax}
                                    onChange={(event) =>
                                        setModifierMax(event.target.value)
                                    }
                                    placeholder="حداکثر"
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                />
                                <Button
                                    type="submit"
                                    disabled={submitting || !props.canManage}
                                    className="sm:col-span-4"
                                >
                                    ایجاد گروه افزودنی
                                </Button>
                            </form>
                            <form
                                className="grid gap-2 sm:grid-cols-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    post(
                                        '/menu/modifiers',
                                        {
                                            group_id: Number(modifierGroupId),
                                            name: modifierName,
                                            price_delta: modifierPrice,
                                        },
                                        'گزینه افزودنی ثبت شد.',
                                        () => {
                                            setModifierName('');
                                            setModifierPrice('0');
                                        },
                                    );
                                }}
                            >
                                <select
                                    aria-label="گروه گزینه"
                                    required
                                    value={modifierGroupId}
                                    onChange={(event) =>
                                        setModifierGroupId(event.target.value)
                                    }
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">گروه گزینه</option>
                                    {activeModifierGroups.map((group) => (
                                        <option key={group.id} value={group.id}>
                                            {group.name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    aria-label="نام گزینه افزودنی"
                                    required
                                    maxLength={120}
                                    value={modifierName}
                                    onChange={(event) =>
                                        setModifierName(event.target.value)
                                    }
                                    placeholder="نام گزینه"
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                />
                                <MoneyInput
                                    aria-label="مابه‌التفاوت قیمت افزودنی"
                                    required
                                    value={modifierPrice}
                                    onValueChange={setModifierPrice}
                                    currency={workspace.currency}
                                    placeholder={
                                        'مابه‌التفاوت (' +
                                        workspace.currency +
                                        ')'
                                    }
                                />
                                <Button
                                    type="submit"
                                    disabled={
                                        submitting ||
                                        !props.canManage ||
                                        activeModifierGroups.length === 0
                                    }
                                    className="sm:col-span-3"
                                >
                                    ثبت گزینه افزودنی
                                </Button>
                            </form>
                            <form
                                className="grid gap-2 sm:grid-cols-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    post(
                                        '/menu/items/' +
                                            attachItemId +
                                            '/modifier-groups',
                                        { group_id: Number(attachGroupId) },
                                        'گروه به قلم منو متصل شد.',
                                        () => setAttachGroupId(''),
                                    );
                                }}
                            >
                                <select
                                    aria-label="قلم منو برای اتصال"
                                    required
                                    value={attachItemId}
                                    onChange={(event) =>
                                        setAttachItemId(event.target.value)
                                    }
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">قلم منو</option>
                                    {availableItems.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    aria-label="گروه افزودنی برای اتصال"
                                    required
                                    value={attachGroupId}
                                    onChange={(event) =>
                                        setAttachGroupId(event.target.value)
                                    }
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">گروه افزودنی</option>
                                    {activeModifierGroups.map((group) => (
                                        <option key={group.id} value={group.id}>
                                            {group.name}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    type="submit"
                                    disabled={
                                        submitting ||
                                        !props.canManage ||
                                        availableItems.length === 0 ||
                                        activeModifierGroups.length === 0
                                    }
                                >
                                    اتصال گروه به قلم
                                </Button>
                            </form>
                            <div className="space-y-2">
                                {modifierGroups.map((group) => {
                                    const history = configurationHistory(
                                        'modifier_group',
                                        group.id,
                                    );
                                    return (
                                        <div
                                            key={group.id}
                                            className="space-y-2 rounded-lg border p-3 text-sm"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    {group.name} ·{' '}
                                                    {group.min_selections}-
                                                    {group.max_selections}{' '}
                                                    انتخاب ·{' '}
                                                    {
                                                        modifiers.filter(
                                                            (modifier) =>
                                                                modifier.group_id ===
                                                                group.id,
                                                        ).length
                                                    }{' '}
                                                    گزینه
                                                </span>
                                                <div className="flex items-center gap-2">
                                                    <Badge
                                                        variant={
                                                            group.status ===
                                                            'active'
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {group.status ===
                                                        'active'
                                                            ? 'فعال'
                                                            : 'غیرفعال'}
                                                    </Badge>
                                                    {props.canManage && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting
                                                            }
                                                            onClick={() =>
                                                                toggleConfiguration(
                                                                    'modifier_group',
                                                                    group.id,
                                                                    group.revision,
                                                                    group.status ===
                                                                        'active'
                                                                        ? 'inactive'
                                                                        : 'active',
                                                                    'وضعیت گروه افزودنی تغییر کرد.',
                                                                )
                                                            }
                                                        >
                                                            {group.status ===
                                                            'active'
                                                                ? 'غیرفعال‌سازی'
                                                                : 'فعال‌سازی'}
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                            {history.length > 0 && (
                                                <details className="text-xs">
                                                    <summary className="cursor-pointer text-muted-foreground">
                                                        تاریخچه گروه (
                                                        {history.length})
                                                    </summary>
                                                    <ol className="mt-2 space-y-1 border-r pr-3">
                                                        {history.map(
                                                            (event) => (
                                                                <li
                                                                    key={
                                                                        event.id
                                                                    }
                                                                >
                                                                    {configurationStateLabel(
                                                                        event.fromState,
                                                                    )}{' '}
                                                                    ←{' '}
                                                                    {configurationStateLabel(
                                                                        event.toState,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {new Date(
                                                                        event.occurredAt,
                                                                    ).toLocaleString(
                                                                        'fa-IR',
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
                                    );
                                })}
                            </div>
                            <div className="space-y-2">
                                {modifiers.map((modifier) => {
                                    const history = configurationHistory(
                                        'modifier',
                                        modifier.id,
                                    );
                                    return (
                                        <div
                                            key={modifier.id}
                                            className="space-y-2 rounded-lg border p-3 text-sm"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span>
                                                    {modifier.name} ·{' '}
                                                    {money(
                                                        modifier.price_delta,
                                                        modifier.currency,
                                                    )}
                                                </span>
                                                <div className="flex items-center gap-2">
                                                    <Badge
                                                        variant={
                                                            modifier.is_available
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {modifier.is_available
                                                            ? 'موجود'
                                                            : 'ناموجود'}
                                                    </Badge>
                                                    {props.canManage && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting ||
                                                                (!modifier.is_available &&
                                                                    modifier.group_status !==
                                                                        'active')
                                                            }
                                                            onClick={() =>
                                                                toggleConfiguration(
                                                                    'modifier',
                                                                    modifier.id,
                                                                    modifier.revision,
                                                                    modifier.is_available
                                                                        ? 'unavailable'
                                                                        : 'available',
                                                                    'وضعیت افزودنی تغییر کرد.',
                                                                )
                                                            }
                                                        >
                                                            {modifier.is_available
                                                                ? 'ناموجود کردن'
                                                                : 'فعال‌سازی'}
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                            {history.length > 0 && (
                                                <details className="text-xs">
                                                    <summary className="cursor-pointer text-muted-foreground">
                                                        تاریخچه افزودنی (
                                                        {history.length})
                                                    </summary>
                                                    <ol className="mt-2 space-y-1 border-r pr-3">
                                                        {history.map(
                                                            (event) => (
                                                                <li
                                                                    key={
                                                                        event.id
                                                                    }
                                                                >
                                                                    {configurationStateLabel(
                                                                        event.fromState,
                                                                    )}{' '}
                                                                    ←{' '}
                                                                    {configurationStateLabel(
                                                                        event.toState,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {new Date(
                                                                        event.occurredAt,
                                                                    ).toLocaleString(
                                                                        'fa-IR',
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
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {pageMode === 'all' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>ثبت سفارش جدید</CardTitle>
                            <CardDescription>
                                چند قلم و افزودنی را به سبد اضافه کنید؛ قیمت و
                                Snapshot نهایی در سرور ثبت می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={createOrder}
                                className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
                            >
                                <select
                                    aria-label="کانال سفارش"
                                    value={channel}
                                    onChange={(event) => {
                                        setChannel(event.target.value);
                                        setOrderTable('');
                                        setOrderReservation('');
                                    }}
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="dine_in">سالن</option>
                                    <option value="takeaway">بیرون‌بر</option>
                                </select>
                                {channel === 'dine_in' && (
                                    <select
                                        aria-label="رزرو حاضر مهمان"
                                        value={orderReservation}
                                        onChange={(event) => {
                                            const value = event.target.value;
                                            const reservation =
                                                arrivedReservations.find(
                                                    (item) =>
                                                        String(item.id) ===
                                                        value,
                                                );
                                            setOrderReservation(value);
                                            setOrderTable(
                                                reservation
                                                    ? String(
                                                          reservation.tableId,
                                                      )
                                                    : '',
                                            );
                                        }}
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">بدون رزرو حاضر</option>
                                        {arrivedReservations.map(
                                            (reservation) => (
                                                <option
                                                    key={reservation.id}
                                                    value={reservation.id}
                                                >
                                                    رزرو #{reservation.id} ·{' '}
                                                    {reservation.guestName} ·
                                                    میز{' '}
                                                    {reservation.tableNumber}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                )}
                                {channel === 'dine_in' && (
                                    <select
                                        aria-label="میز سفارش"
                                        required
                                        value={orderTable}
                                        disabled={Boolean(
                                            selectedOrderReservation,
                                        )}
                                        onChange={(event) => {
                                            setOrderTable(event.target.value);
                                            setOrderReservation('');
                                        }}
                                        className="h-11 rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">
                                            انتخاب میز آزاد
                                        </option>
                                        {selectedOrderReservation ? (
                                            <option
                                                value={
                                                    selectedOrderReservation.tableId
                                                }
                                            >
                                                میز{' '}
                                                {
                                                    selectedOrderReservation.tableNumber
                                                }{' '}
                                                · رزرو حاضر
                                            </option>
                                        ) : (
                                            availableTables.map((table) => (
                                                <option
                                                    key={table.id}
                                                    value={table.id}
                                                >
                                                    میز {table.table_number} ·{' '}
                                                    {table.capacity} نفر
                                                </option>
                                            ))
                                        )}
                                    </select>
                                )}
                                <select
                                    aria-label="قلم سفارش"
                                    value={orderMenuItem}
                                    onChange={(event) => {
                                        setOrderMenuItem(event.target.value);
                                        setSelectedModifierIds([]);
                                    }}
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">انتخاب قلم منو</option>
                                    {availableItems.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name} ·{' '}
                                            {money(item.price, item.currency)}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    aria-label="تعداد سفارش"
                                    type="number"
                                    min={1}
                                    max={1000}
                                    required
                                    value={quantity}
                                    onChange={(event) =>
                                        setQuantity(event.target.value)
                                    }
                                    className="h-11 rounded-md border bg-background px-3 text-sm"
                                />
                                <Button
                                    type="button"
                                    disabled={
                                        submitting ||
                                        !props.canManage ||
                                        !orderMenuItem
                                    }
                                    onClick={addOrderLine}
                                >
                                    <Plus className="size-4" /> افزودن قلم
                                </Button>
                                {selectedModifierGroups.length > 0 && (
                                    <div className="rounded-lg border p-3 sm:col-span-2 xl:col-span-5">
                                        <p className="mb-2 text-sm font-medium">
                                            افزودنی‌های قلم انتخاب‌شده
                                        </p>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            {selectedModifierGroups.map(
                                                (group) => {
                                                    const selectedCount =
                                                        selectedModifierIds.filter(
                                                            (id) =>
                                                                modifiers.find(
                                                                    (
                                                                        modifier,
                                                                    ) =>
                                                                        modifier.id ===
                                                                        id,
                                                                )?.group_id ===
                                                                group.id,
                                                        ).length;
                                                    return (
                                                        <fieldset
                                                            key={group.id}
                                                            className="space-y-2 rounded-md bg-muted/30 p-3"
                                                        >
                                                            <legend className="text-sm font-medium">
                                                                {group.name} ·{' '}
                                                                {
                                                                    group.min_selections
                                                                }{' '}
                                                                تا{' '}
                                                                {
                                                                    group.max_selections
                                                                }{' '}
                                                                انتخاب
                                                            </legend>
                                                            {selectedItemModifiers
                                                                .filter(
                                                                    (
                                                                        modifier,
                                                                    ) =>
                                                                        modifier.group_id ===
                                                                        group.id,
                                                                )
                                                                .map(
                                                                    (
                                                                        modifier,
                                                                    ) => {
                                                                        const checked =
                                                                            selectedModifierIds.includes(
                                                                                modifier.id,
                                                                            );
                                                                        return (
                                                                            <label
                                                                                key={
                                                                                    modifier.id
                                                                                }
                                                                                className="flex items-center justify-between gap-2 text-sm"
                                                                            >
                                                                                <span className="flex items-center gap-2">
                                                                                    <input
                                                                                        type="checkbox"
                                                                                        checked={
                                                                                            checked
                                                                                        }
                                                                                        disabled={
                                                                                            !checked &&
                                                                                            selectedCount >=
                                                                                                group.max_selections
                                                                                        }
                                                                                        onChange={(
                                                                                            event,
                                                                                        ) =>
                                                                                            setSelectedModifierIds(
                                                                                                (
                                                                                                    current,
                                                                                                ) =>
                                                                                                    event
                                                                                                        .target
                                                                                                        .checked
                                                                                                        ? [
                                                                                                              ...current,
                                                                                                              modifier.id,
                                                                                                          ]
                                                                                                        : current.filter(
                                                                                                              (
                                                                                                                  id,
                                                                                                              ) =>
                                                                                                                  id !==
                                                                                                                  modifier.id,
                                                                                                          ),
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                    {
                                                                                        modifier.name
                                                                                    }
                                                                                </span>
                                                                                <span className="text-muted-foreground tabular-nums">
                                                                                    {money(
                                                                                        modifier.price_delta,
                                                                                        modifier.currency,
                                                                                    )}
                                                                                </span>
                                                                            </label>
                                                                        );
                                                                    },
                                                                )}
                                                        </fieldset>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </div>
                                )}
                                {orderLines.length > 0 && (
                                    <div className="space-y-2 rounded-lg border p-3 sm:col-span-2 xl:col-span-5">
                                        <div className="flex items-center justify-between">
                                            <p className="text-sm font-semibold">
                                                اقلام سفارش ({orderLines.length})
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    setOrderLines([])
                                                }
                                            >
                                                پاک‌کردن سبد
                                            </Button>
                                        </div>
                                        {orderLines.map((line) => {
                                            const item = menuItems.find(
                                                (candidate) =>
                                                    candidate.id ===
                                                    line.menuItemId,
                                            );
                                            const names = line.modifierIds
                                                .map(
                                                    (id) =>
                                                        modifiers.find(
                                                            (modifier) =>
                                                                modifier.id ===
                                                                id,
                                                        )?.name,
                                                )
                                                .filter(Boolean);
                                            return (
                                                <div
                                                    key={line.key}
                                                    className="flex items-center justify-between gap-2 rounded-md bg-muted/30 p-2 text-sm"
                                                >
                                                    <div>
                                                        <p className="font-medium">
                                                            {item?.name ??
                                                                'قلم #' +
                                                                    line.menuItemId}{' '}
                                                            × {line.quantity}
                                                        </p>
                                                        {names.length > 0 && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {names.join(
                                                                    '، ',
                                                                )}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setOrderLines(
                                                                (current) =>
                                                                    current.filter(
                                                                        (
                                                                            entry,
                                                                        ) =>
                                                                            entry.key !==
                                                                            line.key,
                                                                    ),
                                                            )
                                                        }
                                                    >
                                                        حذف
                                                    </Button>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                                <input
                                    aria-label="یادداشت سفارش"
                                    maxLength={1000}
                                    value={orderNotes}
                                    onChange={(event) =>
                                        setOrderNotes(event.target.value)
                                    }
                                    placeholder="یادداشت سفارش (اختیاری)"
                                    className="h-11 rounded-md border bg-background px-3 text-sm sm:col-span-2 xl:col-span-5"
                                />
                                <Button
                                    type="submit"
                                    disabled={
                                        submitting ||
                                        !props.canManage ||
                                        orderLines.length === 0 ||
                                        (channel === 'dine_in' && !orderTable)
                                    }
                                    className="sm:col-span-2 xl:col-span-5"
                                >
                                    <Utensils className="size-4" /> ثبت سفارش (
                                    {orderLines.length})
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {(pageMode === 'all' || pageMode === 'billing') && (
                    <Card data-lenya-tour-target="restaurant-billing-queue">
                        <CardHeader>
                            <CardTitle>صف سفارش‌ها</CardTitle>
                            <CardDescription>
                                وضعیت‌ها و تاریخچه از سرور خوانده می‌شوند؛ انتقال
                                وضعیت با revision و کلید یکتا انجام می‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {orders.length === 0 ? (
                                <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
                                    <Coffee className="mx-auto mb-2 size-7" />
                                    سفارشی برای این شعبه ثبت نشده است.
                                </div>
                            ) : (
                                orders.map((order) => {
                                    const next = (
                                        {
                                            submitted: 'confirmed',
                                            confirmed: 'preparing',
                                            preparing: 'ready',
                                            ready: 'completed',
                                        } as Record<string, string>
                                    )[order.status];
                                    return (
                                        <article
                                            key={order.id}
                                            className="space-y-3 rounded-xl border p-4"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p className="font-semibold">
                                                        سفارش #
                                                        {order.id.toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {order.channel ===
                                                        'dine_in'
                                                            ? 'سالن'
                                                            : order.channel ===
                                                                'takeaway'
                                                              ? 'بیرون‌بر'
                                                              : 'ارسال'}{' '}
                                                        ·{' '}
                                                        {order.table_id
                                                            ? 'میز مرتبط'
                                                            : 'بدون میز'}{' '}
                                                        ·{' '}
                                                        {new Date(
                                                            order.created_at,
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                        )}
                                                    </p>
                                                </div>
                                                <Badge variant="outline">
                                                    {orderStatus[
                                                        order.status
                                                    ] ?? order.status}
                                                </Badge>
                                            </div>
                                            <ul className="space-y-1 text-sm">
                                                {order.items.map((item) => (
                                                    <li
                                                        key={item.id}
                                                        className="flex flex-wrap justify-between gap-2"
                                                    >
                                                        <span>
                                                            {item.item_name} ×{' '}
                                                            {item.quantity}
                                                            {item.modifiers
                                                                ?.length
                                                                ? ' · ' +
                                                                  item.modifiers
                                                                      .map(
                                                                          (
                                                                              modifier,
                                                                          ) =>
                                                                              modifier.modifier_name,
                                                                      )
                                                                      .join(
                                                                          '، ',
                                                                      )
                                                                : ''}
                                                        </span>
                                                        <span className="tabular-nums">
                                                            {item.unit_price ===
                                                            null
                                                                ? '—'
                                                                : money(
                                                                      item.unit_price,
                                                                      item.currency,
                                                                  )}{' '}
                                                            / واحد
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                            {order.notes && (
                                                <p className="text-sm text-muted-foreground">
                                                    یادداشت: {order.notes}
                                                </p>
                                            )}
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted/30 p-3 text-sm">
                                                <span className="text-muted-foreground">
                                                    جمع سفارش · بدون
                                                    مالیات/تخفیف
                                                </span>
                                                <span className="font-semibold tabular-nums">
                                                    {props.canViewFinance &&
                                                    order.totalAmount !== null
                                                        ? money(
                                                              order.totalAmount,
                                                              order.currency,
                                                          )
                                                        : '—'}
                                                </span>
                                            </div>
                                            {order.settlement && (
                                                <div className="rounded-lg border border-emerald-500/30 p-3 text-sm">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <Badge>تسویه‌شده</Badge>
                                                        <span className="font-semibold tabular-nums">
                                                            {money(
                                                                order.settlement
                                                                    .amount,
                                                                order.settlement
                                                                    .currency,
                                                            )}
                                                        </span>
                                                    </div>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {new Date(
                                                            order.settlement
                                                                .settledAt,
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        · سند دفترکل #
                                                        {
                                                            order.settlement
                                                                .ledgerEntryId
                                                        }
                                                    </p>
                                                </div>
                                            )}
                                            {order.bills.length > 0 && (
                                                <section className="space-y-3 rounded-xl border p-3">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            <h3 className="font-semibold">
                                                                صورت‌حساب‌های
                                                                تفکیکی
                                                            </h3>
                                                            <p className="text-xs text-muted-foreground">
                                                                تخفیف و مالیات
                                                                هر فاکتور
                                                                Snapshot شده‌اند؛
                                                                هر فاکتور
                                                                می‌تواند چند
                                                                پرداخت داشته
                                                                باشد.
                                                            </p>
                                                        </div>
                                                        <Badge variant="outline">
                                                            {
                                                                order.bills.filter(
                                                                    (bill) =>
                                                                        bill.status ===
                                                                        'settled',
                                                                ).length
                                                            }{' '}
                                                            از{' '}
                                                            {order.bills.length}{' '}
                                                            تسویه
                                                        </Badge>
                                                    </div>
                                                    {order.bills.map((bill) => (
                                                        <article
                                                            key={bill.id}
                                                            className="space-y-3 rounded-lg bg-muted/20 p-3"
                                                        >
                                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                                <div>
                                                                    <p className="font-semibold">
                                                                        {
                                                                            bill.label
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            bill.billNumber
                                                                        }
                                                                    </p>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        {bill.status ===
                                                                        'settled'
                                                                            ? 'تسویه‌شده'
                                                                            : bill.status ===
                                                                                'partial'
                                                                              ? 'پرداخت جزئی'
                                                                              : 'در انتظار پرداخت'}
                                                                    </p>
                                                                </div>
                                                                <Badge
                                                                    variant={
                                                                        bill.status ===
                                                                        'settled'
                                                                            ? 'secondary'
                                                                            : 'outline'
                                                                    }
                                                                >
                                                                    {bill.status ===
                                                                    'settled'
                                                                        ? 'تسویه کامل'
                                                                        : bill.status ===
                                                                            'partial'
                                                                          ? 'بخشی پرداخت شده'
                                                                          : 'باز'}
                                                                </Badge>
                                                            </div>
                                                            <div className="grid gap-2 text-sm sm:grid-cols-2 xl:grid-cols-4">
                                                                <div>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        جمع اقلام
                                                                    </p>
                                                                    <p className="font-semibold tabular-nums">
                                                                        {money(
                                                                            bill.subtotalAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </p>
                                                                </div>
                                                                <div>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        تخفیف
                                                                    </p>
                                                                    <p className="font-semibold tabular-nums">
                                                                        {money(
                                                                            bill.discountAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </p>
                                                                </div>
                                                                <div>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        مالیات (
                                                                        {
                                                                            bill.taxRate
                                                                        }
                                                                        ٪)
                                                                    </p>
                                                                    <p className="font-semibold tabular-nums">
                                                                        {money(
                                                                            bill.taxAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </p>
                                                                </div>
                                                                <div>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        مبلغ
                                                                        نهایی
                                                                    </p>
                                                                    <p className="font-semibold tabular-nums">
                                                                        {money(
                                                                            bill.totalAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </p>
                                                                </div>
                                                            </div>
                                                            <div
                                                                role="region"
                                                                aria-label="جدول اقلام صورتحساب رستوران؛ پیمایش افقی"
                                                                tabIndex={0}
                                                                className="overflow-x-auto rounded-md border"
                                                            >
                                                                <table className="w-full min-w-[440px] text-right text-xs">
                                                                    <thead className="bg-muted/50">
                                                                        <tr>
                                                                            <th className="px-3 py-2">
                                                                                قلم
                                                                            </th>
                                                                            <th className="px-3 py-2">
                                                                                تعداد
                                                                            </th>
                                                                            <th className="px-3 py-2">
                                                                                مبلغ
                                                                                واحد
                                                                            </th>
                                                                            <th className="px-3 py-2">
                                                                                جمع
                                                                            </th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody className="divide-y">
                                                                        {bill.items.map(
                                                                            (
                                                                                item,
                                                                            ) => (
                                                                                <tr
                                                                                    key={
                                                                                        item.id
                                                                                    }
                                                                                >
                                                                                    <td className="px-3 py-2">
                                                                                        {
                                                                                            item.itemName
                                                                                        }
                                                                                    </td>
                                                                                    <td className="px-3 py-2 tabular-nums">
                                                                                        {
                                                                                            item.quantity
                                                                                        }
                                                                                    </td>
                                                                                    <td className="px-3 py-2 tabular-nums">
                                                                                        {money(
                                                                                            item.unitAmount,
                                                                                            item.currency,
                                                                                        )}
                                                                                    </td>
                                                                                    <td className="px-3 py-2 tabular-nums">
                                                                                        {money(
                                                                                            item.lineTotal,
                                                                                            item.currency,
                                                                                        )}
                                                                                    </td>
                                                                                </tr>
                                                                            ),
                                                                        )}
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm">
                                                                <span>
                                                                    پرداخت‌شده:{' '}
                                                                    <strong>
                                                                        {money(
                                                                            bill.paidAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </strong>
                                                                </span>
                                                                <span>
                                                                    مانده:{' '}
                                                                    <strong>
                                                                        {money(
                                                                            bill.remainingAmount,
                                                                            bill.currency,
                                                                        )}
                                                                    </strong>
                                                                </span>
                                                            </div>
                                                            {bill.payments
                                                                .length > 0 && (
                                                                <details className="rounded-md border p-3 text-xs">
                                                                    <summary className="cursor-pointer font-medium">
                                                                        تاریخچه
                                                                        پرداخت‌ها
                                                                        (
                                                                        {
                                                                            bill
                                                                                .payments
                                                                                .length
                                                                        }
                                                                        )
                                                                    </summary>
                                                                    <ol className="mt-2 space-y-2">
                                                                        {bill.payments.map(
                                                                            (
                                                                                payment,
                                                                                index,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        payment.ledgerEntryId +
                                                                                        '-' +
                                                                                        index
                                                                                    }
                                                                                    className="flex flex-wrap justify-between gap-2"
                                                                                >
                                                                                    <span>
                                                                                        {new Date(
                                                                                            payment.settledAt,
                                                                                        ).toLocaleString(
                                                                                            'fa-IR',
                                                                                        )}{' '}
                                                                                        ·
                                                                                        دفترکل
                                                                                        #
                                                                                        {
                                                                                            payment.ledgerEntryId
                                                                                        }
                                                                                    </span>
                                                                                    <strong>
                                                                                        {money(
                                                                                            payment.amount,
                                                                                            payment.currency,
                                                                                        )}
                                                                                    </strong>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ol>
                                                                </details>
                                                            )}
                                                            {props.canSettle &&
                                                                [
                                                                    'open',
                                                                    'partial',
                                                                ].includes(
                                                                    bill.status,
                                                                ) && (
                                                                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                مبلغ
                                                                                این
                                                                                پرداخت
                                                                            </span>
                                                                            <MoneyInput
                                                                                value={
                                                                                    billPaymentAmounts[
                                                                                        bill
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                }
                                                                                onValueChange={(
                                                                                    value,
                                                                                ) =>
                                                                                    setBillPaymentAmounts(
                                                                                        (
                                                                                            current,
                                                                                        ) => ({
                                                                                            ...current,
                                                                                            [bill.id]:
                                                                                                value,
                                                                                        }),
                                                                                    )
                                                                                }
                                                                                currency={
                                                                                    bill.currency
                                                                                }
                                                                                min="0.0001"
                                                                                max={
                                                                                    bill.remainingAmount
                                                                                }
                                                                                density="compact"
                                                                                placeholder={
                                                                                    bill.remainingAmount
                                                                                }
                                                                            />
                                                                        </label>
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                حساب
                                                                                دریافت
                                                                                وجه
                                                                            </span>
                                                                            <select
                                                                                value={
                                                                                    billPaymentAccounts[
                                                                                        bill
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    setBillPaymentAccounts(
                                                                                        (
                                                                                            current,
                                                                                        ) => ({
                                                                                            ...current,
                                                                                            [bill.id]:
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                        }),
                                                                                    )
                                                                                }
                                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                                            >
                                                                                <option value="">
                                                                                    انتخاب
                                                                                    حساب
                                                                                </option>
                                                                                {props.financialAccounts.map(
                                                                                    (
                                                                                        account,
                                                                                    ) => (
                                                                                        <option
                                                                                            key={
                                                                                                account.id
                                                                                            }
                                                                                            value={
                                                                                                account.id
                                                                                            }
                                                                                        >
                                                                                            {
                                                                                                account.name
                                                                                            }{' '}
                                                                                            ·{' '}
                                                                                            {
                                                                                                account.currency
                                                                                            }
                                                                                        </option>
                                                                                    ),
                                                                                )}
                                                                            </select>
                                                                        </label>
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                دسته
                                                                                درآمد
                                                                            </span>
                                                                            <select
                                                                                value={
                                                                                    billPaymentCategories[
                                                                                        bill
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    setBillPaymentCategories(
                                                                                        (
                                                                                            current,
                                                                                        ) => ({
                                                                                            ...current,
                                                                                            [bill.id]:
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                        }),
                                                                                    )
                                                                                }
                                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                                            >
                                                                                <option value="">
                                                                                    انتخاب
                                                                                    دسته
                                                                                </option>
                                                                                {props.incomeCategories.map(
                                                                                    (
                                                                                        category,
                                                                                    ) => (
                                                                                        <option
                                                                                            key={
                                                                                                category.id
                                                                                            }
                                                                                            value={
                                                                                                category.id
                                                                                            }
                                                                                        >
                                                                                            {
                                                                                                category.name
                                                                                            }
                                                                                        </option>
                                                                                    ),
                                                                                )}
                                                                            </select>
                                                                        </label>
                                                                        <Button
                                                                            type="button"
                                                                            className="self-end"
                                                                            disabled={
                                                                                submitting ||
                                                                                props
                                                                                    .financialAccounts
                                                                                    .length ===
                                                                                    0 ||
                                                                                props
                                                                                    .incomeCategories
                                                                                    .length ===
                                                                                    0
                                                                            }
                                                                            onClick={() =>
                                                                                payBill(
                                                                                    order,
                                                                                    bill,
                                                                                )
                                                                            }
                                                                        >
                                                                            ثبت
                                                                            پرداخت
                                                                        </Button>
                                                                    </div>
                                                                )}
                                                        </article>
                                                    ))}
                                                </section>
                                            )}
                                            {props.canSettle &&
                                                order.status === 'completed' &&
                                                !order.settlement &&
                                                order.bills.length === 0 &&
                                                !billDrafts[order.id] && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        disabled={submitting}
                                                        onClick={() =>
                                                            startBillDraft(
                                                                order,
                                                            )
                                                        }
                                                    >
                                                        صدور فاکتور تفکیکی
                                                    </Button>
                                                )}
                                            {props.canSettle &&
                                                order.status === 'completed' &&
                                                !order.settlement &&
                                                order.bills.length === 0 &&
                                                billDrafts[order.id] && (
                                                    <section className="space-y-3 rounded-xl border border-dashed p-3">
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <div>
                                                                <h3 className="font-semibold">
                                                                    تقسیم سفارش
                                                                    به فاکتور
                                                                </h3>
                                                                <p className="text-xs text-muted-foreground">
                                                                    مجموع تعداد
                                                                    تخصیص‌یافته
                                                                    در فاکتورها
                                                                    باید دقیقاً
                                                                    با تعداد
                                                                    سفارش برابر
                                                                    باشد.
                                                                </p>
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    addBillDraft(
                                                                        order,
                                                                    )
                                                                }
                                                                disabled={
                                                                    submitting ||
                                                                    billDrafts[
                                                                        order.id
                                                                    ].length >=
                                                                        50
                                                                }
                                                            >
                                                                <Plus className="size-4" />{' '}
                                                                فاکتور جدید
                                                            </Button>
                                                        </div>
                                                        <div className="rounded-lg border bg-background p-3 text-xs">
                                                            {order.items.map(
                                                                (item) => {
                                                                    const allocated =
                                                                        sumDecimalAmounts(
                                                                            billDrafts[
                                                                                order
                                                                                    .id
                                                                            ].map(
                                                                                (
                                                                                    draft,
                                                                                ) =>
                                                                                    draft
                                                                                        .quantities[
                                                                                        item
                                                                                            .id
                                                                                    ] ||
                                                                                    '0',
                                                                            ),
                                                                        );
                                                                    const comparison =
                                                                        allocated ===
                                                                        null
                                                                            ? null
                                                                            : compareDecimalAmounts(
                                                                                  allocated,
                                                                                  String(
                                                                                      item.quantity,
                                                                                  ),
                                                                              );
                                                                    const remaining =
                                                                        allocated ===
                                                                        null
                                                                            ? null
                                                                            : remainingDecimalAmount(
                                                                                  String(
                                                                                      item.quantity,
                                                                                  ),
                                                                                  allocated,
                                                                              );
                                                                    const excess =
                                                                        allocated ===
                                                                        null
                                                                            ? null
                                                                            : remainingDecimalAmount(
                                                                                  allocated,
                                                                                  String(
                                                                                      item.quantity,
                                                                                  ),
                                                                              );
                                                                    const allocationComplete =
                                                                        comparison ===
                                                                        0;
                                                                    const overAllocated =
                                                                        comparison ===
                                                                        1;
                                                                    const allocationLabel =
                                                                        allocationComplete
                                                                            ? 'تخصیص کامل'
                                                                            : comparison ===
                                                                                null
                                                                              ? 'مقدار نامعتبر'
                                                                              : overAllocated
                                                                                ? 'اضافه تخصیص ' +
                                                                                  (excess ??
                                                                                      '0.0000')
                                                                                : 'باقی‌مانده ' +
                                                                                  (remaining ??
                                                                                      '0.0000');
                                                                    return (
                                                                        <p
                                                                            key={
                                                                                item.id
                                                                            }
                                                                            className="flex flex-wrap justify-between gap-2 border-b py-1 last:border-0"
                                                                        >
                                                                            <span>
                                                                                {
                                                                                    item.item_name
                                                                                }{' '}
                                                                                ·
                                                                                سفارش{' '}
                                                                                {
                                                                                    item.quantity
                                                                                }
                                                                            </span>
                                                                            <strong
                                                                                className={
                                                                                    allocationComplete
                                                                                        ? 'text-emerald-600'
                                                                                        : overAllocated ||
                                                                                            comparison ===
                                                                                                null
                                                                                          ? 'text-destructive'
                                                                                          : 'text-amber-600'
                                                                                }
                                                                            >
                                                                                {
                                                                                    allocationLabel
                                                                                }
                                                                            </strong>
                                                                        </p>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                        {billDrafts[
                                                            order.id
                                                        ].map(
                                                            (draft, index) => (
                                                                <article
                                                                    key={
                                                                        draft.key
                                                                    }
                                                                    className="space-y-3 rounded-lg border p-3"
                                                                >
                                                                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                عنوان
                                                                                فاکتور
                                                                            </span>
                                                                            <input
                                                                                required
                                                                                maxLength={
                                                                                    100
                                                                                }
                                                                                value={
                                                                                    draft.label
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateBillDraft(
                                                                                        order.id,
                                                                                        draft.key,
                                                                                        {
                                                                                            label: event
                                                                                                .target
                                                                                                .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                                            />
                                                                        </label>
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                نوع
                                                                                تخفیف
                                                                            </span>
                                                                            <select
                                                                                value={
                                                                                    draft.discountType
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateBillDraft(
                                                                                        order.id,
                                                                                        draft.key,
                                                                                        {
                                                                                            discountType:
                                                                                                event
                                                                                                    .target
                                                                                                    .value as BillDraft['discountType'],
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                                            >
                                                                                <option value="none">
                                                                                    بدون
                                                                                    تخفیف
                                                                                </option>
                                                                                <option value="fixed">
                                                                                    مبلغ
                                                                                    ثابت
                                                                                </option>
                                                                                <option value="percent">
                                                                                    درصدی
                                                                                </option>
                                                                            </select>
                                                                        </label>
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                {draft.discountType ===
                                                                                'percent'
                                                                                    ? 'درصد تخفیف'
                                                                                    : 'مبلغ تخفیف'}
                                                                            </span>
                                                                            {draft.discountType ===
                                                                            'fixed' ? (
                                                                                <MoneyInput
                                                                                    value={
                                                                                        draft.discountValue
                                                                                    }
                                                                                    onValueChange={(
                                                                                        value,
                                                                                    ) =>
                                                                                        updateBillDraft(
                                                                                            order.id,
                                                                                            draft.key,
                                                                                            {
                                                                                                discountValue:
                                                                                                    value,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                    currency={
                                                                                        workspace.currency
                                                                                    }
                                                                                    min="0"
                                                                                    density="compact"
                                                                                />
                                                                            ) : (
                                                                                <input
                                                                                    type="number"
                                                                                    min="0"
                                                                                    max="100"
                                                                                    step="0.0001"
                                                                                    value={
                                                                                        draft.discountValue
                                                                                    }
                                                                                    disabled={
                                                                                        draft.discountType ===
                                                                                        'none'
                                                                                    }
                                                                                    onChange={(
                                                                                        event,
                                                                                    ) =>
                                                                                        updateBillDraft(
                                                                                            order.id,
                                                                                            draft.key,
                                                                                            {
                                                                                                discountValue:
                                                                                                    event
                                                                                                        .target
                                                                                                        .value,
                                                                                            },
                                                                                        )
                                                                                    }
                                                                                    className="h-11 rounded-md border bg-background px-3 text-sm disabled:opacity-50"
                                                                                />
                                                                            )}
                                                                        </label>
                                                                        <label className="grid gap-1 text-xs">
                                                                            <span>
                                                                                نرخ
                                                                                مالیات
                                                                                (درصد)
                                                                            </span>
                                                                            <input
                                                                                type="number"
                                                                                min="0"
                                                                                max="100"
                                                                                step="0.0001"
                                                                                value={
                                                                                    draft.taxRate
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateBillDraft(
                                                                                        order.id,
                                                                                        draft.key,
                                                                                        {
                                                                                            taxRate:
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                                            />
                                                                        </label>
                                                                    </div>
                                                                    <div className="space-y-2">
                                                                        {order.items.map(
                                                                            (
                                                                                item,
                                                                            ) => (
                                                                                <label
                                                                                    key={
                                                                                        item.id
                                                                                    }
                                                                                    className="grid grid-cols-[minmax(0,1fr)_120px] items-center gap-3 text-sm"
                                                                                >
                                                                                    <span className="min-w-0">
                                                                                        {
                                                                                            item.item_name
                                                                                        }{' '}
                                                                                        <span className="text-xs text-muted-foreground">
                                                                                            /{' '}
                                                                                            {
                                                                                                item.quantity
                                                                                            }{' '}
                                                                                            عدد
                                                                                        </span>
                                                                                    </span>
                                                                                    <input
                                                                                        type="number"
                                                                                        min="0"
                                                                                        max={
                                                                                            item.quantity
                                                                                        }
                                                                                        step="0.0001"
                                                                                        inputMode="decimal"
                                                                                        value={
                                                                                            draft
                                                                                                .quantities[
                                                                                                item
                                                                                                    .id
                                                                                            ] ??
                                                                                            ''
                                                                                        }
                                                                                        onChange={(
                                                                                            event,
                                                                                        ) =>
                                                                                            updateBillQuantity(
                                                                                                order.id,
                                                                                                draft.key,
                                                                                                item.id,
                                                                                                event
                                                                                                    .target
                                                                                                    .value,
                                                                                            )
                                                                                        }
                                                                                        className="h-9 w-full rounded-md border bg-background px-2 text-sm"
                                                                                        placeholder="۰"
                                                                                    />
                                                                                </label>
                                                                            ),
                                                                        )}
                                                                    </div>
                                                                    {index >
                                                                        0 && (
                                                                        <div className="flex justify-end">
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="ghost"
                                                                                className="text-destructive"
                                                                                onClick={() =>
                                                                                    setBillDrafts(
                                                                                        (
                                                                                            current,
                                                                                        ) => ({
                                                                                            ...current,
                                                                                            [order.id]:
                                                                                                current[
                                                                                                    order
                                                                                                        .id
                                                                                                ].filter(
                                                                                                    (
                                                                                                        item,
                                                                                                    ) =>
                                                                                                        item.key !==
                                                                                                        draft.key,
                                                                                                ),
                                                                                        }),
                                                                                    )
                                                                                }
                                                                            >
                                                                                حذف
                                                                                فاکتور
                                                                            </Button>
                                                                        </div>
                                                                    )}
                                                                </article>
                                                            ),
                                                        )}
                                                        <div className="flex flex-wrap gap-2">
                                                            <Button
                                                                type="button"
                                                                disabled={
                                                                    submitting ||
                                                                    !billAllocationComplete(
                                                                        order,
                                                                    )
                                                                }
                                                                onClick={() =>
                                                                    createBills(
                                                                        order,
                                                                    )
                                                                }
                                                            >
                                                                صدور فاکتورها
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                disabled={
                                                                    submitting
                                                                }
                                                                onClick={() =>
                                                                    setBillDrafts(
                                                                        (
                                                                            current,
                                                                        ) => {
                                                                            const next =
                                                                                {
                                                                                    ...current,
                                                                                };
                                                                            delete next[
                                                                                order
                                                                                    .id
                                                                            ];
                                                                            return next;
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                انصراف
                                                            </Button>
                                                        </div>
                                                    </section>
                                                )}
                                            {props.canSettle &&
                                                order.status === 'completed' &&
                                                !order.settlement &&
                                                order.bills.length === 0 &&
                                                !billDrafts[order.id] && (
                                                    <div className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto]">
                                                        <label className="grid gap-1 text-xs">
                                                            <span>
                                                                حساب دریافت وجه
                                                            </span>
                                                            <select
                                                                required
                                                                value={
                                                                    settlementAccounts[
                                                                        order.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSettlementAccounts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [order.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    انتخاب حساب
                                                                    (تسویه کامل
                                                                    قدیمی)
                                                                </option>
                                                                {props.financialAccounts.map(
                                                                    (
                                                                        account,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                account.id
                                                                            }
                                                                            value={
                                                                                account.id
                                                                            }
                                                                        >
                                                                            {
                                                                                account.name
                                                                            }{' '}
                                                                            ·{' '}
                                                                            {
                                                                                account.currency
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        <label className="grid gap-1 text-xs">
                                                            <span>
                                                                دسته درآمد
                                                            </span>
                                                            <select
                                                                required
                                                                value={
                                                                    settlementCategories[
                                                                        order.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSettlementCategories(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [order.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    انتخاب دسته
                                                                </option>
                                                                {props.incomeCategories.map(
                                                                    (
                                                                        category,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                category.id
                                                                            }
                                                                            value={
                                                                                category.id
                                                                            }
                                                                        >
                                                                            {
                                                                                category.name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        <Button
                                                            type="button"
                                                            className="self-end"
                                                            disabled={
                                                                submitting ||
                                                                props
                                                                    .financialAccounts
                                                                    .length ===
                                                                    0 ||
                                                                props
                                                                    .incomeCategories
                                                                    .length ===
                                                                    0
                                                            }
                                                            onClick={() =>
                                                                settleOrder(
                                                                    order,
                                                                )
                                                            }
                                                        >
                                                            تسویه کامل قدیمی
                                                        </Button>
                                                    </div>
                                                )}
                                            {props.canSettle &&
                                                order.status === 'completed' &&
                                                !order.settlement && (
                                                    <div className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto]">
                                                        <label className="grid gap-1 text-xs">
                                                            <span>
                                                                حساب دریافت وجه
                                                            </span>
                                                            <select
                                                                required
                                                                value={
                                                                    settlementAccounts[
                                                                        order.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSettlementAccounts(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [order.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    انتخاب حساب
                                                                </option>
                                                                {props.financialAccounts.map(
                                                                    (
                                                                        account,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                account.id
                                                                            }
                                                                            value={
                                                                                account.id
                                                                            }
                                                                        >
                                                                            {
                                                                                account.name
                                                                            }{' '}
                                                                            ·{' '}
                                                                            {
                                                                                account.currency
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        <label className="grid gap-1 text-xs">
                                                            <span>
                                                                دسته درآمد
                                                            </span>
                                                            <select
                                                                required
                                                                value={
                                                                    settlementCategories[
                                                                        order.id
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setSettlementCategories(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            [order.id]:
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                        }),
                                                                    )
                                                                }
                                                                className="h-11 rounded-md border bg-background px-3 text-sm"
                                                            >
                                                                <option value="">
                                                                    انتخاب دسته
                                                                </option>
                                                                {props.incomeCategories.map(
                                                                    (
                                                                        category,
                                                                    ) => (
                                                                        <option
                                                                            key={
                                                                                category.id
                                                                            }
                                                                            value={
                                                                                category.id
                                                                            }
                                                                        >
                                                                            {
                                                                                category.name
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </label>
                                                        <Button
                                                            type="button"
                                                            className="self-end"
                                                            disabled={
                                                                submitting ||
                                                                props
                                                                    .financialAccounts
                                                                    .length ===
                                                                    0 ||
                                                                props
                                                                    .incomeCategories
                                                                    .length ===
                                                                    0
                                                            }
                                                            onClick={() =>
                                                                settleOrder(
                                                                    order,
                                                                )
                                                            }
                                                        >
                                                            تسویه و ثبت درآمد
                                                        </Button>
                                                    </div>
                                                )}
                                            {order.events?.length > 0 && (
                                                <details className="rounded-lg bg-muted/30 p-3 text-xs">
                                                    <summary className="cursor-pointer font-medium">
                                                        تاریخچه سفارش (
                                                        {order.events.length})
                                                    </summary>
                                                    <ol className="mt-2 space-y-2 border-r pr-3">
                                                        {order.events.map(
                                                            (event) => (
                                                                <li
                                                                    key={
                                                                        event.id
                                                                    }
                                                                >
                                                                    <p>
                                                                        {orderStatus[
                                                                            event
                                                                                .toStatus
                                                                        ] ??
                                                                            event.toStatus}{' '}
                                                                        ·{' '}
                                                                        {new Date(
                                                                            event.occurredAt,
                                                                        ).toLocaleString(
                                                                            'fa-IR',
                                                                        )}{' '}
                                                                        ·{' '}
                                                                        {event.actorName ??
                                                                            'کاربر'}
                                                                    </p>
                                                                    {event.reason && (
                                                                        <p className="mt-0.5 text-muted-foreground">
                                                                            دلیل:{' '}
                                                                            {
                                                                                event.reason
                                                                            }
                                                                        </p>
                                                                    )}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ol>
                                                </details>
                                            )}
                                            <div className="flex flex-wrap items-end gap-2 border-t pt-3">
                                                {next && (
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            submitting ||
                                                            !props.canManage
                                                        }
                                                        onClick={() =>
                                                            transition(
                                                                order,
                                                                next,
                                                            )
                                                        }
                                                    >
                                                        <CheckCircle2 className="size-4" />{' '}
                                                        {orderStatus[next]}
                                                    </Button>
                                                )}
                                                {[
                                                    'submitted',
                                                    'confirmed',
                                                    'preparing',
                                                    'ready',
                                                ].includes(order.status) && (
                                                    <div className="flex min-w-[14rem] flex-1 gap-2">
                                                        <input
                                                            aria-label={
                                                                'دلیل لغو سفارش ' +
                                                                order.id
                                                            }
                                                            maxLength={500}
                                                            value={
                                                                cancelReason[
                                                                    order.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setCancelReason(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [order.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            placeholder="دلیل لغو (برای لغو الزامی)"
                                                            className="h-9 min-w-0 flex-1 rounded-md border bg-background px-3 text-xs"
                                                        />
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={
                                                                submitting ||
                                                                !props.canManage ||
                                                                !(
                                                                    cancelReason[
                                                                        order.id
                                                                    ] ?? ''
                                                                ).trim()
                                                            }
                                                            onClick={() =>
                                                                transition(
                                                                    order,
                                                                    'cancelled',
                                                                )
                                                            }
                                                        >
                                                            لغو سفارش
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                        </article>
                                    );
                                })
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="rounded-xl border border-dashed p-4 text-sm leading-6 text-muted-foreground">
                    چرخه سفارش، رزرو میز، صف انتظار، صف آشپزخانه و تسویه کامل از
                    مسیر دفترکل مشترک متصل‌اند. مقصد سفارش ارسال، فاکتور مستقل،
                    مالیات و تخفیف تا تعیین قرارداد و سیاست محصول فعال نیستند؛
                    هیچ مبلغ یا قاعده تجاری در مرورگر حدس زده نمی‌شود.
                </div>
            </div>
        </>
    );
}
