<?php

namespace App\Services\Financial;

use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateFinancialCategory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly ChartOfAccounts $chart,
    ) {}

    public function execute(Workspace $workspace, User $actor, string $type, string $name, string $icon = 'shapes', string $color = '#64748b'): FinancialCategory
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $type, $name, $icon, $color, $tenant): FinancialCategory {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanManageWorkspaceWide($lockedWorkspace, $tenant, $actor);

            $name = trim($name);

            if (! in_array($type, FinancialCategory::TYPES, true)) {
                throw ValidationException::withMessages([
                    'type' => 'نوع دسته‌بندی معتبر نیست.',
                ]);
            }

            $duplicate = FinancialCategory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('type', $type)
                ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'این دسته‌بندی از قبل وجود دارد.',
                ]);
            }

            $category = FinancialCategory::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'type' => $type,
                'name' => $name,
                'icon' => $icon,
                'color' => $color,
                'is_active' => true,
                'is_system' => false,
            ]);

            // Keep the new category immediately available to ledger posting.
            $this->chart->ensure($lockedWorkspace, $actor);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.category.created',
                (int) $category->getKey(),
                ['type' => $category->type],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: $lockedWorkspace->isPersonal() ? 'personal-finance' : 'workspace',
                properties: ['feature_key' => 'financial.category.create'],
            );

            return $category;
        });
    }
}
