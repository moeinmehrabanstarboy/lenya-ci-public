<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\IndustryPacks\InstallWorkspaceIndustryPack;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\OrganizationBusinessType;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly InstallWorkspaceIndustryPack $industryPackInstaller,
    ) {}

    public function execute(
        User $owner,
        array $workspaceData,
        array $organizationData
    ): Workspace {
        $profileId = $workspaceData['workspace_profile']
            ?? WorkspaceProfileCatalog::profileForBusinessType(
                isset($organizationData['business_type'])
                    ? (string) $organizationData['business_type']
                    : null,
            );
        if (
            ! is_string($profileId)
            || ! in_array($profileId, WorkspaceProfileCatalog::selectableIds(), true)
        ) {
            throw ValidationException::withMessages([
                'workspace_profile' => 'پروفایل انتخاب‌شده برای ایجاد فضای کاری جدید معتبر نیست.',
            ]);
        }

        $profile = WorkspaceProfileCatalog::find($profileId);

        if ($profile === null) {
            throw ValidationException::withMessages([
                'workspace_profile' => 'پروفایل فعالیت انتخاب‌شده معتبر نیست.',
            ]);
        }

        $organizationData = $this->normalizeOrganizationProfile(
            $profile,
            $organizationData,
        );

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $owner,
            $workspaceData,
            $organizationData,
            $profileId,
        ): Workspace {
            // Lock the persisted account before Tenant membership, then
            // subscription. This serializes account disablement and membership
            // suspension with direct service invocation as well as HTTP requests.
            $lockedOwner = User::query()
                ->whereKey($owner->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedOwner || $lockedOwner->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot create business Workspaces.');
            }

            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $lockedOwner->getKey())
                ->lockForUpdate()
                ->first();

            if (! $membership || $membership->role !== 'owner' || $membership->status !== 'active') {
                throw new AuthorizationException('Only an enabled active Tenant owner can create a business Workspace.');
            }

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
                'workspace_profile' => $profileId,
                'name' => $name,
                'slug' => $slug,
                'personal_tenant_id' => null,
            ]);

            // Keep database defaults when optional organization fields are explicitly null.
            $organizationAttributes = array_filter(
                $organizationData,
                static fn (mixed $value): bool => $value !== null,
            );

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

            // Install the server-owned, versioned pack inside the same transaction
            // as Workspace creation so partially provisioned workspaces cannot escape.
            $this->industryPackInstaller->execute(
                $workspace,
                $owner,
                isset($workspaceData['optional_modules'])
                    ? $workspaceData['optional_modules']
                    : null,
            );

            $intelligence = app(RecordPlatformIntelligenceEvent::class);
            $intelligence->record(
                eventName: 'workspace.created',
                userId: (int) $owner->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $workspace->getKey(),
                module: 'workspace',
                properties: ['workspace_type' => 'business'],
            );
            $intelligence->record(
                eventName: 'feature.used',
                userId: (int) $owner->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $workspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.business.create'],
            );

            return $workspace->load([
                'organization',
                'branches',
            ]);
        });
    }

    /**
     * Keep the selected profile family and the Organization's structured
     * attributes consistent even when this service is called outside HTTP.
     *
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $organizationData
     * @return array<string, mixed>
     */
    private function normalizeOrganizationProfile(array $profile, array $organizationData): array
    {
        $family = $profile['family'] ?? null;

        if ($family === 'commercial') {
            if (filled($organizationData['industry_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.industry_type' => 'پروفایل تجاری نمی‌تواند نوع فعالیت صنعتی داشته باشد.',
                ]);
            }

            if (filled($organizationData['contracting_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.contracting_type' => 'پروفایل تجاری نمی‌تواند نوع فعالیت پیمانکاری داشته باشد.',
                ]);
            }

            $expectedBusinessType = $profile['business_type'] ?? null;
            $submittedBusinessType = $organizationData['business_type'] ?? $expectedBusinessType;

            if ($expectedBusinessType !== null) {
                try {
                    $canonicalBusinessType = OrganizationBusinessType::normalize(
                        (string) $submittedBusinessType,
                    );
                } catch (ValidationException) {
                    throw ValidationException::withMessages([
                        'organization.business_type' => 'نوع فعالیت با پروفایل تجاری انتخاب‌شده سازگار نیست.',
                    ]);
                }

                if ($canonicalBusinessType !== $expectedBusinessType) {
                    throw ValidationException::withMessages([
                        'organization.business_type' => 'نوع فعالیت با پروفایل تجاری انتخاب‌شده سازگار نیست.',
                    ]);
                }

                $organizationData['business_type'] = $canonicalBusinessType;
            } else {
                $organizationData['business_type'] = null;
            }

            $organizationData['industry_type'] = null;
            $organizationData['contracting_type'] = null;

            return $organizationData;
        }

        if ($family === 'industrial') {
            if (filled($organizationData['business_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.business_type' => 'پروفایل صنعتی نمی‌تواند نوع فعالیت تجاری داشته باشد.',
                ]);
            }

            if (filled($organizationData['contracting_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.contracting_type' => 'پروفایل صنعتی نمی‌تواند نوع فعالیت پیمانکاری داشته باشد.',
                ]);
            }

            $expectedIndustryType = $profile['industry_type'] ?? null;
            $submittedIndustryType = $organizationData['industry_type'] ?? $expectedIndustryType;

            if (
                ! is_string($expectedIndustryType)
                || $submittedIndustryType !== $expectedIndustryType
                || ! in_array($expectedIndustryType, WorkspaceProfileCatalog::industryTypes(), true)
            ) {
                throw ValidationException::withMessages([
                    'organization.industry_type' => 'نوع فعالیت صنعتی با پروفایل انتخاب‌شده سازگار نیست.',
                ]);
            }

            $organizationData['business_type'] = null;
            $organizationData['industry_type'] = $expectedIndustryType;
            $organizationData['contracting_type'] = null;

            return $organizationData;
        }

        if ($family === 'contracting') {
            if (filled($organizationData['business_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.business_type' => 'پروفایل پیمانکاری نمی‌تواند نوع فعالیت تجاری داشته باشد.',
                ]);
            }

            if (filled($organizationData['industry_type'] ?? null)) {
                throw ValidationException::withMessages([
                    'organization.industry_type' => 'پروفایل پیمانکاری نمی‌تواند نوع فعالیت صنعتی داشته باشد.',
                ]);
            }

            $expectedContractingType = $profile['contracting_type'] ?? null;
            $submittedContractingType = $organizationData['contracting_type'] ?? $expectedContractingType;

            if (
                ! is_string($expectedContractingType)
                || $submittedContractingType !== $expectedContractingType
                || ! in_array($expectedContractingType, WorkspaceProfileCatalog::contractingTypes(), true)
            ) {
                throw ValidationException::withMessages([
                    'organization.contracting_type' => 'نوع فعالیت پیمانکاری با پروفایل انتخاب‌شده سازگار نیست.',
                ]);
            }

            $organizationData['business_type'] = null;
            $organizationData['industry_type'] = null;
            $organizationData['contracting_type'] = $expectedContractingType;

            return $organizationData;
        }

        throw ValidationException::withMessages([
            'workspace_profile' => 'خانواده فعالیت پشتیبانی نمی‌شود.',
        ]);
    }
}
