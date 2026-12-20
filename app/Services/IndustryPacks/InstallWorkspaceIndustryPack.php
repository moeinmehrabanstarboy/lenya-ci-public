<?php

namespace App\Services\IndustryPacks;

use App\Models\IndustryPackInstallation;
use App\Models\IndustryPackInstallationEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IndustryPacks\IndustryPackManifest;
use App\Support\IndustryPacks\IndustryPackSettingsSchemaRegistry;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InstallWorkspaceIndustryPack
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly IndustryPackRegistry $registry,
    ) {}

    /**
     * Install or safely upgrade the manifest mapped to the Workspace's persisted profile.
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        ?array $selectedOptionalModules = null,
    ): IndustryPackInstallation
    {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active tenant.');
        }

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $tenant,
            $selectedOptionalModules,
        ): IndustryPackInstallation {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
            );

            $profile = $this->profileAccess->profile($lockedWorkspace);
            $manifest = $this->registry->forProfile((string) $profile['id']);

            if (! $manifest->isPlatformCompatible()) {
                throw ValidationException::withMessages([
                    'pack' => sprintf(
                        'این بسته به نسخه %s یا بالاتر از پلتفرم نیاز دارد.',
                        $manifest->toArray()['min_platform_version'],
                    ),
                ]);
            }

            $otherActivePack = IndustryPackInstallation::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->where('pack_id', '!=', $manifest->id())
                ->lockForUpdate()
                ->first();

            if ($otherActivePack) {
                throw ValidationException::withMessages([
                    'workspace_profile' => 'برای این فضای کاری یک بسته صنفی فعال دیگر ثبت شده است.',
                ]);
            }

            $installation = IndustryPackInstallation::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('pack_id', $manifest->id())
                ->lockForUpdate()
                ->first();

            $selectedOptionals = $this->resolveSelectedOptionalModules(
                $manifest,
                $selectedOptionalModules ?? $this->storedOptionalModules($installation, $manifest),
            );
            $enabledModules = [...$manifest->requiredModules(), ...$selectedOptionals];

            foreach ($enabledModules as $module) {
                $this->profileAccess->assertSupportsModuleForInstallation($lockedWorkspace, $module);
            }

            if (! $installation) {
                $installation = IndustryPackInstallation::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'pack_id' => $manifest->id(),
                    'pack_version' => $manifest->version(),
                    'platform_version' => (string) config('industry-packs.platform_version', '1.0.0'),
                    'profile_id' => $manifest->profileId(),
                    'manifest_hash' => $manifest->hash(),
                    'status' => 'active',
                    'revision' => 1,
                    'enabled_modules' => $enabledModules,
                    'settings' => $manifest->toArray()['settings_schema'] !== null
                        ? IndustryPackSettingsSchemaRegistry::defaults($manifest->toArray()['settings_schema'])
                        : [],
                    'installed_at' => now(),
                    'installed_by' => $actor->getKey(),
                    'last_changed_by' => $actor->getKey(),
                ]);

                $this->recordEvent(
                    $installation,
                    $manifest,
                    'installed',
                    null,
                    $actor,
                );

                return $installation->refresh();
            }

            $fromVersion = $installation->pack_version;

            if (version_compare($manifest->version(), $fromVersion, '<')) {
                throw ValidationException::withMessages([
                    'pack' => sprintf(
                        'نسخه نصب‌شده %s از نسخه موجود %s جدیدتر است؛ کاهش نسخه مجاز نیست.',
                        $fromVersion,
                        $manifest->version(),
                    ),
                ]);
            }

            $sameVersion = $fromVersion === $manifest->version();
            $sameManifest = hash_equals($installation->manifest_hash, $manifest->hash());

            if ($sameVersion && ! $sameManifest) {
                throw ValidationException::withMessages([
                    'pack' => 'محتوای بسته بدون افزایش نسخه تغییر کرده است؛ انتشار نسخه جدید الزامی است.',
                ]);
            }

            if ($installation->status === 'active' && $sameVersion && $sameManifest) {
                return $installation;
            }

            $wasDisabled = $installation->status === 'disabled';
            $eventType = $wasDisabled && $sameVersion ? 'enabled' : 'upgraded';
            $nextRevision = (int) $installation->revision + 1;

            $installation->forceFill([
                'pack_version' => $manifest->version(),
                'platform_version' => (string) config('industry-packs.platform_version', '1.0.0'),
                'profile_id' => $manifest->profileId(),
                'manifest_hash' => $manifest->hash(),
                'status' => 'active',
                'revision' => $nextRevision,
                'enabled_modules' => $enabledModules,
                'upgraded_at' => $sameVersion ? $installation->upgraded_at : now(),
                'disabled_at' => null,
                'last_changed_by' => $actor->getKey(),
            ])->save();

            $this->recordEvent(
                $installation,
                $manifest,
                $eventType,
                $fromVersion,
                $actor,
            );

            return $installation->refresh();
        });
    }


    /**
     * Change only the selected optional modules. Required modules are always
     * retained, and the change is recorded as an immutable lifecycle event.
     *
     * @param  list<string>  $selectedOptionalModules
     */
    public function configure(
        Workspace $workspace,
        User $actor,
        array $selectedOptionalModules,
    ): IndustryPackInstallation {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active tenant.');
        }

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $tenant,
            $selectedOptionalModules,
        ): IndustryPackInstallation {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
            );

            $profile = $this->profileAccess->profile($lockedWorkspace);
            $manifest = $this->registry->forProfile((string) $profile['id']);

            if (! $manifest->isPlatformCompatible()) {
                throw ValidationException::withMessages([
                    'pack' => 'این بسته با نسخه فعلی پلتفرم سازگار نیست.',
                ]);
            }

            $installation = IndustryPackInstallation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('pack_id', $manifest->id())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $installation) {
                throw ValidationException::withMessages([
                    'pack' => 'برای تغییر ماژول‌ها ابتدا بسته صنفی را فعال کنید.',
                ]);
            }

            $selectedOptionals = $this->resolveSelectedOptionalModules(
                $manifest,
                $selectedOptionalModules,
            );
            $enabledModules = [...$manifest->requiredModules(), ...$selectedOptionals];

            foreach ($enabledModules as $module) {
                $this->profileAccess->assertSupportsModuleForInstallation($lockedWorkspace, $module);
            }

            $currentEnabled = $installation->enabled_modules === null
                ? [...$manifest->requiredModules(), ...$manifest->optionalModules()]
                : array_values(array_intersect(
                    [...$manifest->requiredModules(), ...$manifest->optionalModules()],
                    $installation->enabled_modules,
                ));

            if ($currentEnabled === $enabledModules) {
                return $installation;
            }

            $fromVersion = $installation->pack_version;
            $installation->forceFill([
                'enabled_modules' => $enabledModules,
                'revision' => (int) $installation->revision + 1,
                'last_changed_by' => $actor->getKey(),
            ])->save();

            $this->recordEvent(
                $installation,
                $manifest,
                'configured',
                $fromVersion,
                $actor,
            );

            return $installation->refresh();
        });
    }

    /**
     * @param  list<string>|null  $selected
     * @return list<string>
     */
    private function resolveSelectedOptionalModules(
        IndustryPackManifest $manifest,
        ?array $selected,
    ): array {
        $optionalModules = $manifest->optionalModules();
        $selected ??= $optionalModules;

        if (! array_is_list($selected)) {
            throw ValidationException::withMessages([
                'optional_modules' => 'انتخاب ماژول‌های اختیاری معتبر نیست.',
            ]);
        }

        foreach ($selected as $module) {
            if (! is_string($module)) {
                throw ValidationException::withMessages([
                    'optional_modules' => 'شناسه ماژول اختیاری معتبر نیست.',
                ]);
            }
        }

        if (count($selected) !== count(array_unique($selected))
            || array_diff($selected, $optionalModules) !== []) {
            throw ValidationException::withMessages([
                'optional_modules' => 'انتخاب ماژول‌های اختیاری معتبر نیست.',
            ]);
        }

        return array_values(array_filter(
            $optionalModules,
            static fn (string $module): bool => in_array($module, $selected, true),
        ));
    }

    /**
     * A null selection belongs to pre-selection installations and means
     * all currently registered optional modules remain enabled.
     *
     * @return list<string>
     */
    private function storedOptionalModules(
        ?IndustryPackInstallation $installation,
        IndustryPackManifest $manifest,
    ): array {
        if ($installation === null || ! is_array($installation->enabled_modules)) {
            return $manifest->optionalModules();
        }

        return array_values(array_filter(
            $manifest->optionalModules(),
            static fn (string $module): bool => in_array($module, $installation->enabled_modules, true),
        ));
    }


    /**
     * Validate and persist settings through the manifest's server-owned schema.
     *
     * @param  array<string,mixed>  $settings
     */
    public function configureSettings(
        Workspace $workspace,
        User $actor,
        array $settings,
    ): IndustryPackInstallation {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active tenant.');
        }

        return DB::transaction(function () use ($workspace, $actor, $tenant, $settings): IndustryPackInstallation {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
            );

            $profile = $this->profileAccess->profile($lockedWorkspace);
            $manifest = $this->registry->forProfile((string) $profile['id']);

            if (! $manifest->isPlatformCompatible()) {
                throw ValidationException::withMessages([
                    'settings' => 'بسته صنفی با نسخه فعلی پلتفرم سازگار نیست.',
                ]);
            }

            $schemaId = $manifest->toArray()['settings_schema'];

            if (! is_string($schemaId)) {
                throw ValidationException::withMessages([
                    'settings' => 'برای این بسته Schema تنظیمات ثبت نشده است.',
                ]);
            }

            $installation = IndustryPackInstallation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('pack_id', $manifest->id())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $installation) {
                throw ValidationException::withMessages([
                    'settings' => 'برای تغییر تنظیمات ابتدا بسته صنفی را فعال کنید.',
                ]);
            }

            try {
                $normalized = IndustryPackSettingsSchemaRegistry::normalize($schemaId, $settings);
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages([
                    'settings' => $exception->getMessage(),
                ]);
            }

            $currentSettings = $installation->settings
                ?? IndustryPackSettingsSchemaRegistry::defaults($schemaId);

            if ($currentSettings === $normalized) {
                return $installation;
            }

            $fromVersion = $installation->pack_version;
            $installation->forceFill([
                'settings' => $normalized,
                'revision' => (int) $installation->revision + 1,
                'last_changed_by' => $actor->getKey(),
            ])->save();

            $this->recordEvent(
                $installation,
                $manifest,
                'settings_updated',
                $fromVersion,
                $actor,
            );

            return $installation->refresh();
        });
    }

    /**
     * Disable future pack entry points without deleting the installation or its data.
     */
    public function disable(Workspace $workspace, User $actor): IndustryPackInstallation
    {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('Workspace does not belong to the active tenant.');
        }

        return DB::transaction(function () use ($workspace, $actor, $tenant): IndustryPackInstallation {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
            );

            $installation = IndustryPackInstallation::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $installation) {
                $disabledInstallation = IndustryPackInstallation::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('status', 'disabled')
                    ->first();

                if ($disabledInstallation) {
                    return $disabledInstallation;
                }

                abort(404, 'No active industry pack installation exists.');
            }

            $manifest = $this->registry->forProfile($installation->profile_id);

            $installation->forceFill([
                'status' => 'disabled',
                'disabled_at' => now(),
                'revision' => (int) $installation->revision + 1,
                'last_changed_by' => $actor->getKey(),
            ])->save();

            $this->recordEvent(
                $installation,
                $manifest,
                'disabled',
                $installation->pack_version,
                $actor,
            );

            return $installation->refresh();
        });
    }

    private function recordEvent(
        IndustryPackInstallation $installation,
        IndustryPackManifest $manifest,
        string $eventType,
        ?string $fromVersion,
        User $actor,
    ): void {
        $revision = (int) $installation->revision;
        $idempotencyKey = hash('sha256', implode('|', [
            $installation->tenant_id,
            $installation->workspace_id,
            $installation->getKey(),
            $revision,
            $eventType,
        ]));

        IndustryPackInstallationEvent::query()->create([
            'tenant_id' => $installation->tenant_id,
            'workspace_id' => $installation->workspace_id,
            'installation_id' => $installation->getKey(),
            'revision' => $revision,
            'event_type' => $eventType,
            'from_version' => $fromVersion,
            'to_version' => $manifest->version(),
            'manifest_hash' => $manifest->hash(),
            'payload' => [
                'profile_id' => $manifest->profileId(),
                'required_modules' => $manifest->requiredModules(),
                'enabled_modules' => $installation->enabled_modules
                    ?? [...$manifest->requiredModules(), ...$manifest->optionalModules()],
                'settings' => $installation->settings ?? [],
                'capabilities' => $manifest->toArray()['capabilities'],
                'platform_version' => (string) config('industry-packs.platform_version', '1.0.0'),
                'minimum_platform_version' => $manifest->toArray()['min_platform_version'],
            ],
            'idempotency_key' => $idempotencyKey,
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }
}
