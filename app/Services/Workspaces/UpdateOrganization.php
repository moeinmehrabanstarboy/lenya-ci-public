<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateOrganization
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Organization $organization,
        User $user,
        array $data
    ): Organization {
        $tenant = $this->currentTenant->require();

        $allowedFields = [
            'name',
            'legal_name',
            'business_type',
            'registration_number',
            'tax_id',
            'email',
            'phone',
            'website',
            'country_code',
            'province',
            'city',
            'address',
            'postal_code',
            'timezone',
            'currency',
            'currency_precision',
            'rounding_mode',
            'status',
        ];

        $updates = array_intersect_key(
            $data,
            array_flip($allowedFields)
        );

        // These columns are NOT NULL. Blank optional form controls are normalized
        // to null, so treat null as "leave unchanged" rather than writing SQL NULL.
        foreach (['business_type', 'country_code', 'timezone', 'currency'] as $requiredField) {
            if (array_key_exists($requiredField, $updates) && $updates[$requiredField] === null) {
                unset($updates[$requiredField]);
            }
        }

        if (array_key_exists('currency', $updates)) {
            $updates['currency'] = strtoupper(trim((string) $updates['currency']));
        }

        return DB::transaction(function () use (
            $organization,
            $tenant,
            $user,
            $updates,
        ): Organization {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($organization->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $workspace,
                $tenant,
                $user,
                true,
            );

            if (array_key_exists('currency_precision', $updates)
                && ($updates['currency_precision'] < 0 || $updates['currency_precision'] > 4)) {
                throw ValidationException::withMessages([
                    'currency_precision' => 'دقت ارز باید بین صفر تا چهار رقم اعشار باشد.',
                ]);
            }

            if (array_key_exists('rounding_mode', $updates)
                && ! in_array($updates['rounding_mode'], ['half_up', 'half_even', 'down', 'up'], true)) {
                throw ValidationException::withMessages([
                    'rounding_mode' => 'روش گردکردن انتخاب‌شده معتبر نیست.',
                ]);
            }

            if (array_key_exists('currency_precision', $updates)
                && ((int) $updates['currency_precision'] < 0 || (int) $updates['currency_precision'] > 4)) {
                throw ValidationException::withMessages(['currency_precision' => 'دقت ارز باید بین صفر تا چهار رقم اعشار باشد.']);
            }
            if (array_key_exists('rounding_mode', $updates)
                && ! in_array($updates['rounding_mode'], ['half_up', 'half_even', 'down', 'up'], true)) {
                throw ValidationException::withMessages(['rounding_mode' => 'روش گردکردن انتخاب‌شده معتبر نیست.']);
            }
            if (array_key_exists('currency', $updates)
                && preg_match('/^[A-Z]{3}$/', $updates['currency']) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول باید یک کد سه‌حرفی معتبر باشد.',
                ]);
            }

            $lockedOrganization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($organization->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrganization->fill($updates);
            $dirtyAttributes = $lockedOrganization->getDirty();

            // Restaurant menu items snapshot their currency and are linked to
            // historical order lines. Never silently change the organization's
            // currency while those records exist; conversion requires an
            // explicit, audited product workflow and a defined exchange policy.
            if (array_key_exists('currency', $dirtyAttributes)
                && (
                    DB::table('restaurant_menu_items')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->exists()
                    || DB::table('ledger_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->exists()
                    || DB::table('financial_journal_entries')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->exists()
                )) {
                throw ValidationException::withMessages([
                    'currency' => 'ارز مبنای سازمان پس از ثبت تراکنش یا سند عملیاتی قابل تغییر نیست؛ تبدیل ارز به فرایند مهاجرت و بازارزش‌گذاری رسمی نیاز دارد.',
                ]);
            }

            $changedFields = array_keys($dirtyAttributes);

            if ($changedFields === []) {
                return $lockedOrganization;
            }

            $lockedOrganization->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $user,
                'workspace.organization.updated',
                (int) $lockedOrganization->getKey(),
                ['changed_fields' => $changedFields],
            );

            return $lockedOrganization->refresh();
        });
    }
}
