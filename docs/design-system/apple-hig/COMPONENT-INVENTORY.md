# Component Inventory

مبنای فهرست: تطبیق Tree کامل شاخه اختصاصی مأموریت در 2026-12-17 (132 صفحه و 93 کامپوننت). 93 فایل کامپوننت React/TypeScript شناسایی شد. «ثبت‌شده» به معنی بررسی نهایی یا مهاجرت موفق نیست.

## وضعیت
- Inventoried: 93
- Migration complete and accepted: 0/93
- Behavior/accessibility audit complete: 0/93
- Breadcrumb and Skeleton: partial foundation only; visual and keyboard acceptance pending.
- Shared UI primitives در `components/ui` اولویت پایه‌اند.
- همه آیتم‌ها باید با حالت‌های default/hover/focus/active/disabled/loading/success/error/selected متناسب با ماهیتشان بررسی شوند.

## فهرست کامل
| فایل | وضعیت |
|---|---|
| `resources/js/components/ai/action-preview-card.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-chat.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-composer.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-context-panel.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-floating-panel.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-host.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/assistant-message.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/flame-assistant-visual.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/form-draft-card.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ai/lenya-ai-experience.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/alert-error.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-content.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-header.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-logo-icon.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-logo.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-shell.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-sidebar-header.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-sidebar.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/app-top-navigation.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/appearance-tabs.tsx` | متن فارسی و aria-pressed؛ کنتراست inactive و Browser/axe checks passed؛ full keyboard/visual audit pending |
| `resources/js/components/breadcrumbs.tsx` | برش RTL/جهت separator؛ پذیرش بصری و کیبورد pending |
| `resources/js/components/delete-user.tsx` | هشدار حذف حساب و Dialog فارسی؛ permission gate/تأیید رمز حفظ؛ contrast fix و dialog smoke passed؛ submit واقعی اجرا نشده |
| `resources/js/components/heading.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/input-error.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/landing/header.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/landing/hero.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/manage-passkeys.tsx` | عنوان/empty state فارسی؛ server delete و registration حفظ؛ QA pending |
| `resources/js/components/manage-two-factor.tsx` | عنوان و enable/disable فارسی؛ endpoint و confirmation حفظ؛ QA pending |
| `resources/js/components/nav-footer.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/nav-main.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/nav-user.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/passkey-item.tsx` | متن/دیالوگ فارسی و contrast badge اصلاح شد؛ browser confirmation state passed؛ WebAuthn remove flow واقعی pending |
| `resources/js/components/passkey-register.tsx` | فرم نام‌گذاری و state فارسی؛ WebAuthn register حفظ؛ QA pending |
| `resources/js/components/passkey-verify.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/password-input.tsx` | نام فارسی، aria-pressed و Tab keyboard access اصلاح شد؛ Browser Security test passed؛ full keyboard/screen-reader review pending |
| `resources/js/components/pwa/pwa-status.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/text-link.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/two-factor-recovery-codes.tsx` | نمایش/تولید دوباره کدها فارسی؛ پنهان‌سازی و server action حفظ؛ QA pending |
| `resources/js/components/two-factor-setup-modal.tsx` | QR/OTP/manual key فارسی و فیلدهای فنی LTR؛ server confirmation حفظ؛ QA pending |
| `resources/js/components/ui/alert.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/avatar.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/badge.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/breadcrumb.tsx` | aria-current page و RTL partial؛ پذیرش کامل pending |
| `resources/js/components/ui/button.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/card.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/checkbox.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/collapsible.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/dialog.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/dropdown-menu.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/icon.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/input-otp.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/input.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/label.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/money-input.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/navigation-menu.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/persian-date-picker.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/placeholder-pattern.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/select.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/separator.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/sheet.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/sidebar.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/skeleton.tsx` | variantهای شکل‌محور و Reduced Motion partial؛ پذیرش بصری pending |
| `resources/js/components/ui/sonner.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/spinner.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/toggle-group.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/toggle.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/ui/tooltip.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/user-info.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/user-menu-content.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/verticals/personal-finance/finance-kit.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/verticals/personal-finance/finance-select.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/verticals/personal-finance/financial-category-picker.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/verticals/reports/operational-reports-page.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/verticals/vertical-home-link.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/BranchCard.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/BusinessTaskCard.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/BusinessTaskSection.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/LiveElapsedTime.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/OrganizationSection.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/TaskDisclosure.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceBranchSetupDialog.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceCard.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceEmptyState.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceOwnershipRequests.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceQuotaNotice.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceSwitcher.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/core/WorkspaceTenantSwitcher.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/manufacturing/prerequisite-guide-dialog.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/operations/operations-kit.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/operations/operations-live-page.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |
| `resources/js/components/workspaces/WorkflowReturnBanner.tsx` | ثبت‌شده؛ ارزیابی و مهاجرت در انتظار |

## گروه‌بندی و ترتیب بررسی
1. Shell & Navigation: `app-shell`، `app-content`، `app-header`، `app-sidebar`، `app-top-navigation`، `breadcrumbs` و nav components.
2. Shared primitives: `components/ui/*` شامل Button/Card/Input/Select/Dialog/Sheet/Sidebar/Tooltip/Toast/Skeleton/Spinner.
3. Forms & Identity: OTP، MoneyInput، PersianDatePicker، password/passkey/two-factor.
4. Workspace: Workspace/Branch Switcher، Cards، Setup Dialog، Ownership Requests، Quota Notice و Onboarding.
5. Business/Finance: finance kits، reports، operations kit/live page.
6. AI/Landing: فهرست کامپوننت‌های تخصصی؛ منطق و API آن‌ها خارج از بازطراحی بصری تغییر نمی‌کند مگر نیازمند تصمیم جدا باشد.
