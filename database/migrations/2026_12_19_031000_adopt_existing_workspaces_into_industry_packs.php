<?php

use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $platformVersion = (string) config('industry-packs.platform_version', '1.0.0');
        $registry = new IndustryPackRegistry();

        DB::table('workspaces')
            ->where('type', 'business')
            ->orderBy('id')
            ->chunkById(100, function ($workspaces) use ($registry, $platformVersion): void {
                foreach ($workspaces as $workspace) {
                    $actorId = DB::table('workspace_user as workspace_member')
                        ->join('tenant_user as tenant_member', function ($join): void {
                            $join->on('tenant_member.tenant_id', '=', 'workspace_member.tenant_id')
                                ->on('tenant_member.user_id', '=', 'workspace_member.user_id');
                        })
                        ->where('workspace_member.tenant_id', $workspace->tenant_id)
                        ->where('workspace_member.workspace_id', $workspace->id)
                        ->where('workspace_member.status', 'active')
                        ->where('tenant_member.status', 'active')
                        ->whereIn('workspace_member.role', ['owner', 'admin'])
                        ->orderByRaw("CASE WHEN workspace_member.role = 'owner' THEN 0 ELSE 1 END")
                        ->orderBy('workspace_member.user_id')
                        ->value('workspace_member.user_id');

                    // An adoption is a system migration, not a user action. Keep
                    // the installation even when no active owner/admin exists;
                    // nullable actor columns distinguish that case from a real install.

                    $profileId = is_string($workspace->workspace_profile)
                        ? trim($workspace->workspace_profile)
                        : '';

                    if (! WorkspaceProfileCatalog::find($profileId)) {
                        $organization = DB::table('organizations')
                            ->where('tenant_id', $workspace->tenant_id)
                            ->where('workspace_id', $workspace->id)
                            ->first(['industry_type', 'contracting_type', 'business_type']);

                        if (is_string($organization?->industry_type)
                            && WorkspaceProfileCatalog::find('industrial.'.$organization->industry_type)) {
                            $profileId = 'industrial.'.$organization->industry_type;
                        } elseif (is_string($organization?->contracting_type)
                            && WorkspaceProfileCatalog::find('contracting.'.$organization->contracting_type)) {
                            $profileId = 'contracting.'.$organization->contracting_type;
                        } else {
                            $profileId = WorkspaceProfileCatalog::profileForBusinessType(
                                is_string($organization?->business_type)
                                    ? $organization->business_type
                                    : null,
                            );
                        }
                    }

                    $manifest = $registry->find($profileId)
                        ?? $registry->forProfile('commercial.legacy');
                    $timestamp = now();

                    DB::table('industry_pack_installations')->insertOrIgnore([
                        'tenant_id' => $workspace->tenant_id,
                        'workspace_id' => $workspace->id,
                        'pack_id' => $manifest->id(),
                        'pack_version' => $manifest->version(),
                        'platform_version' => $platformVersion,
                        'profile_id' => $manifest->profileId(),
                        'manifest_hash' => $manifest->hash(),
                        'status' => 'active',
                        'revision' => 1,
                        'settings' => json_encode([], JSON_THROW_ON_ERROR),
                        'installed_at' => $timestamp,
                        'installed_by' => is_numeric($actorId) ? (int) $actorId : null,
                        'last_changed_by' => is_numeric($actorId) ? (int) $actorId : null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);

                    $installationId = DB::table('industry_pack_installations')
                        ->where('tenant_id', $workspace->tenant_id)
                        ->where('workspace_id', $workspace->id)
                        ->where('pack_id', $manifest->id())
                        ->value('id');

                    if (! is_numeric($installationId)) {
                        continue;
                    }

                    $idempotencyKey = hash('sha256', implode('|', [
                        'legacy-adoption',
                        $workspace->tenant_id,
                        $workspace->id,
                        $manifest->id(),
                        $manifest->version(),
                    ]));

                    DB::table('industry_pack_installation_events')->insertOrIgnore([
                        'tenant_id' => $workspace->tenant_id,
                        'workspace_id' => $workspace->id,
                        'installation_id' => $installationId,
                        'revision' => 1,
                        'event_type' => 'adopted',
                        'from_version' => null,
                        'to_version' => $manifest->version(),
                        'manifest_hash' => $manifest->hash(),
                        'payload' => json_encode([
                            'profile_id' => $manifest->profileId(),
                            'migration' => 'legacy-workspace-adoption',
                            'platform_version' => $platformVersion,
                            'minimum_platform_version' => $manifest->toArray()['min_platform_version'],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'idempotency_key' => $idempotencyKey,
                        'actor_id' => is_numeric($actorId) ? (int) $actorId : null,
                        'created_at' => $timestamp,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // The installation tables are owned by the preceding schema migration.
        // This data migration is intentionally non-destructive on rollback.
    }
};
