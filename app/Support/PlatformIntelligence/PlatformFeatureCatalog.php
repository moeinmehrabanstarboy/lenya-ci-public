<?php

namespace App\Support\PlatformIntelligence;

final class PlatformFeatureCatalog
{
    /**
     * Only actions that emit a structured feature.used event belong here.
     *
     * @var list<array{key: string, module: string, label: string}>
     */
    private const FEATURES = [
        ['key' => 'workspace.personal.provision', 'module' => 'workspace', 'label' => 'راه‌اندازی فضای شخصی'],
        ['key' => 'workspace.business.create', 'module' => 'workspace', 'label' => 'ایجاد فضای کسب‌وکار'],
        ['key' => 'workspace.branch.create', 'module' => 'workspace', 'label' => 'ایجاد شعبه'],
        ['key' => 'workspace.member.add', 'module' => 'workspace', 'label' => 'ارسال دعوت عضو فضای کاری'],
        ['key' => 'workspace.member.update', 'module' => 'workspace', 'label' => 'مدیریت نقش و وضعیت عضو'],
        ['key' => 'workspace.member.remove', 'module' => 'workspace', 'label' => 'حذف دسترسی عضو'],
        ['key' => 'workspace.role.create', 'module' => 'workspace', 'label' => 'ساخت نقش سفارشی'],
        ['key' => 'financial.account.create', 'module' => 'workspace', 'label' => 'ایجاد حساب مالی'],
        ['key' => 'financial.category.create', 'module' => 'personal-finance', 'label' => 'ایجاد دسته‌بندی مالی شخصی'],
        ['key' => 'workspace.financial-category.create', 'module' => 'workspace', 'label' => 'ایجاد دسته‌بندی مالی فضای کاری'],
        ['key' => 'workspace.cost-center.create', 'module' => 'workspace', 'label' => 'ایجاد مرکز هزینه'],
        ['key' => 'workspace.ledger.transaction.record', 'module' => 'workspace', 'label' => 'ثبت تراکنش دفترکل فضای کاری'],
        ['key' => 'financial.budget.create', 'module' => 'workspace', 'label' => 'ایجاد بودجه'],
        ['key' => 'financial.transaction.record', 'module' => 'personal-finance', 'label' => 'ثبت تراکنش مالی شخصی'],
        ['key' => 'personal-finance.saving-goal.create', 'module' => 'personal-finance', 'label' => 'ایجاد هدف پس‌انداز'],
        ['key' => 'gaming.payment.receive', 'module' => 'gaming', 'label' => 'ثبت دریافت وجه نشست گیمینگ'],
        ['key' => 'projects.project.create', 'module' => 'projects', 'label' => 'ایجاد پروژه پیمانکاری'],
        ['key' => 'projects.contract_revision.approve', 'module' => 'projects', 'label' => 'تأیید اصلاحیه قرارداد'],
        ['key' => 'projects.progress_report.approve', 'module' => 'projects', 'label' => 'تأیید گزارش پیشرفت'],
        ['key' => 'projects.progress_report.reject', 'module' => 'projects', 'label' => 'بازگرداندن گزارش پیشرفت برای اصلاح'],
        ['key' => 'projects.valuation.approve', 'module' => 'projects', 'label' => 'تأیید صورت‌وضعیت پروژه'],
        ['key' => 'projects.stage_weights.approve', 'module' => 'projects', 'label' => 'تصویب وزن مراحل پروژه'],
        ['key' => 'experience.contextual_help.view', 'module' => 'experience', 'label' => 'مشاهده راهنمای زمینه‌محور'],
        ['key' => 'experience.contextual_help.dismiss', 'module' => 'experience', 'label' => 'بستن یا تکمیل راهنمای زمینه‌محور'],
        ['key' => 'experience.onboarding.step.complete', 'module' => 'experience', 'label' => 'تکمیل مرحله شروع کار'],
        ['key' => 'experience.onboarding.step.skip', 'module' => 'experience', 'label' => 'رد کردن مرحله شروع کار'],
        ['key' => 'experience.feature_discovery.view', 'module' => 'experience', 'label' => 'مشاهده مرکز کشف قابلیت‌ها'],
        ['key' => 'experience.feature_discovery.pin', 'module' => 'experience', 'label' => 'سنجاق قابلیت از مرکز کشف'],
        ['key' => 'experience.feature_discovery.unpin', 'module' => 'experience', 'label' => 'برداشتن سنجاق قابلیت از مرکز کشف'],
        ['key' => 'dashboard.layout.save', 'module' => 'dashboard', 'label' => 'ذخیره چیدمان داشبورد'],
        ['key' => 'store.purchase.payment.record', 'module' => 'store', 'label' => 'ثبت پرداخت خرید فروشگاه'],
        ['key' => 'workspace.cheque.settlement.record', 'module' => 'workspace', 'label' => 'ثبت تسویه چک در دفترکل'],
        ['key' => 'workspace.cheque.settlement.allocate', 'module' => 'workspace', 'label' => 'تسویه چندسندی چک'],
        ['key' => 'workspace.cheque.settlement.reverse', 'module' => 'workspace', 'label' => 'برگشت سند تسویه چک'],
        ['key' => 'workspace.cheque.status.transition', 'module' => 'workspace', 'label' => 'تغییر وضعیت چک'],
        ['key' => 'workspace.cheque.reminder.create', 'module' => 'workspace', 'label' => 'ثبت یادآوری سررسید چک'],
        ['key' => 'workspace.cheque.reminder.complete', 'module' => 'workspace', 'label' => 'تکمیل یادآوری چک'],
        ['key' => 'workspace.cheque.reminder.cancel', 'module' => 'workspace', 'label' => 'لغو یادآوری چک'],
        ['key' => 'workspace.cheque.reminder.read', 'module' => 'workspace', 'label' => 'خواندن اعلان یادآوری چک'],
        ['key' => 'workspace.cheque.holder.transfer', 'module' => 'workspace', 'label' => 'انتقال دارنده چک و ثبت ظهرنویسی'],
        ['key' => 'workspace.cheque.calendar.override.disable', 'module' => 'workspace', 'label' => 'غیرفعال‌کردن استثنای تقویم چک'],
        ['key' => 'workspace.financial_receivable.payment.receive', 'module' => 'workspace', 'label' => 'ثبت دریافت مطالبات'],
        ['key' => 'workspace.financial_payable.post', 'module' => 'workspace', 'label' => 'ثبت سند پرداختنی در دفترکل'],
        ['key' => 'workspace.financial_payable.payment.record', 'module' => 'workspace', 'label' => 'ثبت پرداخت بدهی'],
        ['key' => 'operations.inventory.adjustment', 'module' => 'operations', 'label' => 'ثبت تعدیل موجودی'],
        ['key' => 'operations.inventory.transfer', 'module' => 'operations', 'label' => 'انتقال موجودی بین انبارها'],
        ['key' => 'operations.inventory.stocktake', 'module' => 'operations', 'label' => 'ثبت موجودی‌گیری'],
        ['key' => 'operations.purchase.receive', 'module' => 'operations', 'label' => 'دریافت محموله خرید'],
        ['key' => 'operations.purchase.return', 'module' => 'operations', 'label' => 'ثبت مرجوعی خرید'],
        ['key' => 'operations.sale.return', 'module' => 'operations', 'label' => 'ثبت مرجوعی فروش'],
        ['key' => 'operations.sale.finalize', 'module' => 'operations', 'label' => 'نهایی‌سازی فروش'],
        ['key' => 'operations.pos.finalize', 'module' => 'operations', 'label' => 'نهایی‌سازی فروش POS'],
        ['key' => 'operations.cash.shift.open', 'module' => 'operations', 'label' => 'شروع شیفت صندوق'],
        ['key' => 'operations.cash.shift.movement', 'module' => 'operations', 'label' => 'ثبت دریافت یا پرداخت صندوق'],
        ['key' => 'operations.cash.shift.close', 'module' => 'operations', 'label' => 'بستن شیفت صندوق'],
        ['key' => 'workspace.member.bulk_status.update', 'module' => 'workspace', 'label' => 'تغییر گروهی وضعیت اعضای فضا'],
        ['key' => 'workspace.invitation.bulk_revoke', 'module' => 'workspace', 'label' => 'لغو گروهی دعوت‌نامه‌ها'],
        ['key' => 'workspace.branch.member.bulk_status.update', 'module' => 'workspace', 'label' => 'تغییر گروهی وضعیت اعضای شعبه'],
        ['key' => 'workspace.announcement.bulk_mark_read', 'module' => 'workspace', 'label' => 'خوانده‌شده کردن گروهی اعلان‌ها'],
        ['key' => 'workspace.announcement.mark_read', 'module' => 'workspace', 'label' => 'خوانده‌شده کردن یک اعلان'],
        ['key' => 'workspace.bank_reconciliation.import', 'module' => 'workspace', 'label' => 'ورود صورت‌حساب بانکی'],
        ['key' => 'workspace.bank_reconciliation.match', 'module' => 'workspace', 'label' => 'تطبیق تراکنش بانکی با دفترکل'],
        ['key' => 'workspace.bank_reconciliation.cheque_match', 'module' => 'workspace', 'label' => 'تطبیق تراکنش بانکی با چک'],
        ['key' => 'workspace.bank_reconciliation.allocate', 'module' => 'workspace', 'label' => 'تخصیص تراکنش بانکی به چند سند'],
        ['key' => 'workspace.bank_reconciliation.ignore', 'module' => 'workspace', 'label' => 'خروج تراکنش از صف تطبیق'],
        ['key' => 'workspace.bank_reconciliation.restore', 'module' => 'workspace', 'label' => 'بازگردانی تراکنش به صف تطبیق'],
    ];

    /**
     * @return list<array{key: string, module: string, label: string}>
     */
    public static function all(): array
    {
        return self::FEATURES;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::FEATURES, 'key');
    }
}
