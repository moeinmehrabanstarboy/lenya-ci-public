<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        $tenant = $user
            ? app(CurrentTenant::class)->get()
            : null;

        $tenants = $user
            ? $user->tenants()
                ->get(['tenants.id', 'tenants.name'])
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ])
                ->values()
            : [];

        $workspaces = $tenant
            ? $tenant->workspaces()
                ->with([
                    'organization:id,workspace_id,name,business_type',
                ])
                ->withCount('branches')
                ->get([
                    'id',
                    'tenant_id',
                    'type',
                    'name',
                    'slug',
                ])
                ->map(fn ($workspace) => [
                    'id' => $workspace->id,
                    'type' => $workspace->type,
                    'name' => $workspace->name,
                    'slug' => $workspace->slug,
                    'branches_count' => $workspace->branches_count,
                    'organization' => $workspace->organization
                        ? [
                            'name' => $workspace->organization->name,
                            'business_type' => $workspace->organization->business_type,
                        ]
                        : null,
                ])
                ->values()
            : [];

        return [
            ...parent::share($request),

            'name' => config('app.name'),

            'auth' => [
                'user' => $user,
            ],

            'tenancy' => [
                'currentTenant' => $tenant
                    ? [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                    ]
                    : null,

                'tenants' => $tenants,

                'workspaces' => $workspaces,
            ],

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',
        ];
    }
}