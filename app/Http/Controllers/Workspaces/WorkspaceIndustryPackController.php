<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\IndustryPackInstallation;
use App\Models\IndustryPackInstallationEvent;
use App\Models\Workspace;
use App\Services\IndustryPacks\InstallWorkspaceIndustryPack;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\IndustryPacks\IndustryPackSettingsSchemaRegistry;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class WorkspaceIndustryPackController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
        WorkspacePermission $permissions,
        WorkspaceProfileAccess $profileAccess,
        IndustryPackRegistry $registry,
    ): InertiaResponse {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user(),
            false,
            'workspace.view',
        );

        $membership = $workspace->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->firstOrFail();

        $canManage = false;
        if ($permissions->allows(
            $membership->pivot->role,
            'workspace.manage',
            (int) $workspace->getKey(),
        )) {
            try {
                $authorization->assertCanManage(
                    $workspace,
                    $tenant,
                    $request->user(),
                    true,
                );
                $canManage = true;
            } catch (AuthorizationException) {
                // A quota-limited Workspace remains readable but the pack cannot be changed.
            }
        }

        $profile = $profileAccess->profile($workspace);
        $profileId = (string) $profile['id'];
        $manifest = $registry->forProfile($profileId);
        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', $manifest->id())
            ->first();

        $allModules = [...$manifest->requiredModules(), ...$manifest->optionalModules()];
        $enabledModules = is_array($installation?->enabled_modules)
            ? $installation->enabled_modules
            : $allModules;
        $moduleLabels = collect(WorkspaceProfileCatalog::moduleOptions())->keyBy('key');
        $optionalModuleOptions = array_map(
            static function (string $module) use ($moduleLabels): array {
                $option = $moduleLabels->get($module);

                return [
                    'key' => $module,
                    'label' => is_array($option) ? $option['label'] : $module,
                ];
            },
            $manifest->optionalModules(),
        );

        $settingsSchemaId = $manifest->toArray()['settings_schema'];
        $settingsSchema = is_string($settingsSchemaId)
            ? IndustryPackSettingsSchemaRegistry::find($settingsSchemaId)
            : null;
        $settings = is_string($settingsSchemaId)
            ? IndustryPackSettingsSchemaRegistry::normalize(
                $settingsSchemaId,
                $installation?->settings ?? [],
            )
            : [];
        $settingsFields = $settingsSchema === null
            ? []
            : array_map(
                static fn (string $key, array $field): array => ['key' => $key, ...$field],
                array_keys($settingsSchema['fields']),
                array_values($settingsSchema['fields']),
            );

        $events = $installation
            ? IndustryPackInstallationEvent::query()
                ->with('actor:id,name')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('installation_id', $installation->getKey())
                ->orderByDesc('revision')
                ->limit(20)
                ->get()
                ->map(fn (IndustryPackInstallationEvent $event): array => [
                    'id' => $event->getKey(),
                    'revision' => $event->revision,
                    'type' => $event->event_type,
                    'fromVersion' => $event->from_version,
                    'toVersion' => $event->to_version,
                    'createdAt' => $event->created_at?->toIso8601String(),
                    'actor' => $event->actor?->name ?? 'سامانه',
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('workspaces/industry-packs/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'profileId' => $profileId,
            ],
            'pack' => [
                'id' => $manifest->id(),
                'name' => $manifest->toArray()['name'],
                'nameEn' => $manifest->toArray()['name_en'],
                'family' => $manifest->family(),
                'description' => $manifest->toArray()['description'],
                'version' => $manifest->version(),
                'requiredModules' => $manifest->requiredModules(),
                'optionalModules' => $optionalModuleOptions,
                'capabilities' => $manifest->toArray()['capabilities'],
                'routes' => $manifest->toArray()['routes'],
                'navigation' => $manifest->toArray()['navigation'],
                'permissions' => $manifest->toArray()['permissions'],
                'roles' => $manifest->toArray()['roles'],
                'rolePermissions' => $manifest->toArray()['role_permissions'],
                'reports' => $manifest->toArray()['reports'],
                'minPlatformVersion' => $manifest->toArray()['min_platform_version'],
                'compatibility' => $manifest->toArray()['status'] === 'compatibility',
                'platformCompatible' => $manifest->isPlatformCompatible(),
            ],
            'installation' => $installation ? [
                'id' => $installation->getKey(),
                'version' => $installation->pack_version,
                'platformVersion' => $installation->platform_version,
                'status' => $installation->status,
                'revision' => $installation->revision,
                'installedAt' => $installation->installed_at?->toIso8601String(),
                'upgradedAt' => $installation->upgraded_at?->toIso8601String(),
                'disabledAt' => $installation->disabled_at?->toIso8601String(),
            ] : null,
            'enabledModules' => $enabledModules,
            'settings' => $settings,
            'settingsSchema' => $settingsSchema === null ? null : [
                'id' => $settingsSchemaId,
                'label' => $settingsSchema['label'],
                'fields' => $settingsFields,
            ],
            'events' => $events,
            'canManage' => $canManage,
        ]);
    }


    public function configure(
        Request $request,
        Workspace $workspace,
        InstallWorkspaceIndustryPack $installer,
    ): RedirectResponse {
        $validated = $request->validate([
            'optional_modules' => ['present', 'array', 'max:20'],
            'optional_modules.*' => ['required', 'string', 'distinct'],
        ]);

        $installer->configure(
            $workspace,
            $request->user(),
            $validated['optional_modules'],
        );

        return back()->with('status', 'industry-pack-configured');
    }


    public function updateSettings(
        Request $request,
        Workspace $workspace,
        InstallWorkspaceIndustryPack $installer,
    ): RedirectResponse {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        $installer->configureSettings(
            $workspace,
            $request->user(),
            $validated['settings'],
        );

        return back()->with('status', 'industry-pack-settings-updated');
    }

    public function enable(
        Request $request,
        Workspace $workspace,
        InstallWorkspaceIndustryPack $installer,
    ): RedirectResponse {
        $installer->execute($workspace, $request->user());

        return back()->with('status', 'industry-pack-enabled');
    }

    public function disable(
        Request $request,
        Workspace $workspace,
        InstallWorkspaceIndustryPack $installer,
    ): RedirectResponse {
        $installer->disable($workspace, $request->user());

        return back()->with('status', 'industry-pack-disabled');
    }
}
