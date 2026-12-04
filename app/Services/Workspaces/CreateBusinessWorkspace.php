<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\OrganizationBusinessType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
    ) {
    }

    public function execute(
        User $owner,
        array $workspaceData,
        array $organizationData
    ): Workspace {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $owner,
            $workspaceData,
            $organizationData
        ): Workspace {
            // Match the subscription-change lock order: membership, then subscription.
            // This prevents a concurrent role change from racing workspace creation.
            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $owner->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless(
                $membership && $membership->role === 'owner',
                403,
                'Only a tenant owner can create a business workspace.'
            );

            $this->entitlements->assertCanCreateBusinessWorkspace($tenant);

            $name = trim($workspaceData['name']);
            $slug = Str::slug($name);

            if ($slug === '') {
                $slug = preg_replace(
                    '/[^\p{Arabic}\p{L}\p{N}]+/u',
                    '-',
                    $name
                );
                $slug = trim($slug ?? '', '-');
            }

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'The workspace name is invalid.',
                ]);
            }

            $slugExists = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('slug', $slug)
                ->exists();

            if ($slugExists) {
                throw ValidationException::withMessages([
                    'name' => 'A workspace with this name already exists.',
                ]);
            }

            $workspace = Workspace::create([
                'tenant_id' => $tenant->id,
                'type' => 'business',
                'name' => $name,
                'slug' => $slug,
                'personal_tenant_id' => null,
            ]);

            // Keep database defaults when optional organization fields are explicitly null.
            $organizationAttributes = array_filter(
                $organizationData,
                static fn (mixed $value): bool => $value !== null,
            );

            if (isset($organizationAttributes['business_type'])) {
                $organizationAttributes['business_type'] = OrganizationBusinessType::normalize(
                    (string) $organizationAttributes['business_type'],
                );
            }

            if (Schema::hasColumn('organizations', 'currency_precision')
                && ! array_key_exists('currency_precision', $organizationAttributes)) {
                $currency = strtoupper((string) ($organizationAttributes['currency'] ?? 'IRR'));
                $organizationAttributes['currency_precision'] = match ($currency) {
                    'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'IRR', 'JPY', 'KMF', 'KRW', 'PYG',
                    'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' => 0,
                    'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' => 3,
                    'CLF', 'UYW' => 4,
                    default => 2,
                };
            }

            Organization::create([
                ...$organizationAttributes,
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
            ]);

            $workspace->users()->attach($owner->id, [
                'tenant_id' => $tenant->id,
                'role' => 'owner',
                'status' => 'active',
            ]);

            return $workspace->load([
                'organization',
                'branches',
            ]);
        });
    }
}
