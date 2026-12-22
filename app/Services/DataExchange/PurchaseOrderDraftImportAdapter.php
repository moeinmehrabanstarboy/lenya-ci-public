<?php

namespace App\Services\DataExchange;

final class PurchaseOrderDraftImportAdapter extends OrderDraftImportAdapter
{
    public function key(): string
    {
        return 'purchase_order_drafts';
    }

    public function label(): string
    {
        return 'پیش‌نویس سفارش‌های خرید (ردیف‌های دارای شناسه مبدأ مشترک یک سفارش چندقلمی می‌سازند)';
    }

    protected function kind(): string
    {
        return 'purchase';
    }

    protected function ordersTable(): string
    {
        return 'operations_purchase_orders';
    }
}
