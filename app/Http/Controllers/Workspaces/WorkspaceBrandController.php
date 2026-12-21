<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Models\WorkspaceBrand;
use App\Models\WorkspaceBrandAsset;
use App\Services\Workspaces\UpdateWorkspaceBrand;
use App\Services\Workspaces\UploadWorkspaceBrandLogo;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class WorkspaceBrandController extends Controller
{
    public function edit(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
    ): InertiaResponse {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $canManage = false;
        try {
            $authorization->assertCanManage($workspace, $tenant, $request->user(), true);
            $canManage = true;
        } catch (AuthorizationException) {
            // Keep the branding preview available while the Workspace is quota read-only.
        }

        $organization = $workspace->organization;
        $brand = WorkspaceBrand::query()
            ->where('workspace_id', $workspace->getKey())
            ->first();

        $logoIds = [
            'primary' => $brand?->primary_logo_asset_id,
            'light' => $brand?->light_logo_asset_id,
            'dark' => $brand?->dark_logo_asset_id,
            'symbol' => $brand?->symbol_logo_asset_id,
        ];
        $assets = WorkspaceBrandAsset::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', array_values(array_filter($logoIds)))
            ->get()
            ->keyBy('id');

        $logos = [];

        foreach ($logoIds as $variant => $assetId) {
            $asset = $assetId ? $assets->get($assetId) : null;
            $logos[$variant] = $asset ? [
                'id' => $asset->getKey(),
                'url' => route('workspaces.branding.assets.show', [
                    'workspace' => $workspace->getKey(),
                    'asset' => $asset->getKey(),
                ]),
                'mimeType' => $asset->mime_type,
                'revision' => $asset->revision,
                'width' => $asset->width,
                'height' => $asset->height,
            ] : null;
        }

        return Inertia::render('workspaces/branding/edit', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
            ],
            'canManage' => $canManage,
            'organization' => [
                'name' => $organization?->name,
                'email' => $organization?->email,
                'phone' => $organization?->phone,
                'website' => $organization?->website,
                'address' => $organization?->address,
            ],
            'brand' => [
                'displayName' => $brand?->display_name,
                'slogan' => $brand?->slogan,
                'description' => $brand?->description,
                'revision' => $brand?->revision ?? 0,
                'logos' => $logos,
            ],
        ]);
    }

    public function update(
        Request $request,
        Workspace $workspace,
        UpdateWorkspaceBrand $updateBrand,
    ): RedirectResponse {
        $validated = $request->validate([
            'display_name' => ['nullable', 'string', 'max:150'],
            'slogan' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $updateBrand->execute(
            $workspace,
            $request->user(),
            [
                'display_name' => filled($validated['display_name'] ?? null)
                    ? trim((string) $validated['display_name'])
                    : null,
                'slogan' => filled($validated['slogan'] ?? null)
                    ? trim((string) $validated['slogan'])
                    : null,
                'description' => filled($validated['description'] ?? null)
                    ? trim((string) $validated['description'])
                    : null,
            ],
        );

        return back()->with('status', 'workspace-brand-updated');
    }

    public function uploadLogo(
        Request $request,
        Workspace $workspace,
        UploadWorkspaceBrandLogo $uploadLogo,
    ): RedirectResponse {
        $validated = $request->validate([
            'variant' => ['required', 'string', Rule::in(['primary', 'light', 'dark', 'symbol'])],
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $uploadLogo->execute(
            $workspace,
            $request->user(),
            $validated['file'],
            $validated['variant'],
        );

        return back()->with('status', 'workspace-brand-logo-uploaded');
    }

    public function asset(
        Request $request,
        Workspace $workspace,
        WorkspaceBrandAsset $asset,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
    ) {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $request->user(),
            false,
            'workspace.view',
        );

        abort_unless(
            (int) $asset->tenant_id === (int) $tenant->getKey()
            && (int) $asset->workspace_id === (int) $workspace->getKey()
            && $asset->disk === 'local'
            && in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            && str_starts_with(
                $asset->path,
                sprintf('workspaces/%d/%d/branding/', $tenant->getKey(), $workspace->getKey()),
            ),
            404,
        );

        $brand = WorkspaceBrand::query()
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        abort_unless(in_array((int) $asset->getKey(), [
            (int) $brand->primary_logo_asset_id,
            (int) $brand->light_logo_asset_id,
            (int) $brand->dark_logo_asset_id,
            (int) $brand->symbol_logo_asset_id,
        ], true), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($asset->path), 404);
        $stream = $disk->readStream($asset->path);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, [
            'Content-Type' => $asset->mime_type,
            'Content-Disposition' => 'inline; filename="workspace-logo"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
