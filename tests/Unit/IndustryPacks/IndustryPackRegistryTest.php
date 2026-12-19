<?php

namespace Tests\Unit\IndustryPacks;

use App\Support\IndustryPacks\IndustryPackManifest;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class IndustryPackRegistryTest extends TestCase
{
    #[Test]
    public function registry_exposes_a_versioned_manifest_for_every_existing_workspace_profile(): void
    {
        $manifests = app(IndustryPackRegistry::class)->all();

        $this->assertSame(
            WorkspaceProfileCatalog::ids(),
            array_keys($manifests),
        );

        foreach ($manifests as $profileId => $manifest) {
            $this->assertSame($profileId, $manifest->id());
            $this->assertSame($profileId, $manifest->profileId());
            $this->assertSame('1.0.0', $manifest->version());
            $this->assertNotSame('', $manifest->hash());
        }

        $this->assertSame(
            'compatibility',
            $manifests['commercial.legacy']->toArray()['status'],
        );
    }


    #[Test]
    public function registry_keeps_incompatible_packs_loadable_but_marks_them_unavailable(): void
    {
        config(['industry-packs.platform_version' => '1.0.0']);

        $manifestData = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifestData['min_platform_version'] = '2.0.0';

        $manifest = IndustryPackManifest::fromArray($manifestData);

        $this->assertFalse($manifest->isPlatformCompatible());
        $this->assertTrue($manifest->isPlatformCompatible('2.0.0'));
        $this->assertCount(
            count(WorkspaceProfileCatalog::ids()),
            app(IndustryPackRegistry::class)->all(),
        );
    }

    #[Test]
    public function manifest_rejects_duplicate_dependencies(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['dependencies'] = [
            ['id' => 'commercial.retail', 'version' => '1.0.0'],
            ['id' => 'commercial.retail', 'version' => '1.0.0'],
        ];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }



    #[Test]
    public function manifest_permissions_are_all_assignable_by_the_workspace_role_catalogue(): void
    {
        $assignable = app(WorkspacePermissionCatalog::class)->assignableKeys();
        $manifests = app(IndustryPackRegistry::class)->all();

        foreach ($manifests as $manifest) {
            $this->assertSame(
                [],
                array_values(array_diff($manifest->toArray()['permissions'], $assignable)),
                "Manifest [{$manifest->id()}] must only reference assignable permissions.",
            );
        }
    }

    #[Test]
    public function every_manifest_route_contribution_resolves_to_an_existing_named_route(): void
    {
        $routeNames = collect(app(IndustryPackRegistry::class)->all())
            ->flatMap(static fn ($manifest): array => $manifest->toArray()['routes'])
            ->unique()
            ->values();

        $this->assertNotEmpty($routeNames);

        foreach ($routeNames as $routeName) {
            $this->assertTrue(
                Route::has($routeName),
                "Industry Pack contribution [{$routeName}] must resolve to a registered Laravel route.",
            );
        }
    }

    #[Test]
    public function manifest_rejects_route_contributions_outside_the_server_owned_catalogue(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['routes'][] = 'admin.secrets.dump';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_unknown_executable_or_unregistered_fields(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['runtime_code'] = 'return true;';

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_modules_outside_the_selected_profile(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['required_modules'] = ['manufacturing'];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }

    #[Test]
    public function manifest_rejects_duplicate_or_malformed_capability_identifiers(): void
    {
        $manifest = app(IndustryPackRegistry::class)
            ->forProfile('commercial.retail')
            ->toArray();
        $manifest['capabilities'] = ['catalog.read', 'catalog.read'];

        $this->expectException(InvalidArgumentException::class);

        IndustryPackManifest::fromArray($manifest);
    }
}
