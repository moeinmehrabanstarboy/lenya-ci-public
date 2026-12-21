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
        return 'پیش‌نویس سفارش‌های خرید (هر ردیف یک سفارش تک‌قلمی)';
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
