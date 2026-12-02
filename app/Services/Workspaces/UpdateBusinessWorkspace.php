<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    /**
     * Update the operator-managed identity of a business workspace.
     *
     * @param array{name: string} $data
     */
    public function execute(Workspace $workspace, User $actor, array $data): Workspace
    {
        $tenant = $this->currentTenant->require();
        $name = trim($data['name']);

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نام فضای کاری را وارد کنید.',
            ]);
        }

        try {
            return DB::transaction(function () use ($workspace, $tenant, $actor, $name): Workspace {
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

                $slug = $this->makeSlug($name);

                $slugExists = Workspace::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('slug', $slug)
                    ->where('workspaces.id', '<>', $lockedWorkspace->getKey())
                    ->exists();

                if ($slugExists) {
                    throw ValidationException::withMessages([
                        'name' => 'فضای کاری دیگری با این نام وجود دارد.',
                    ]);
                }

                $lockedWorkspace->fill([
                    'name' => $name,
                    'slug' => $slug,
                ]);

                $changedFields = array_keys($lockedWorkspace->getDirty());

                if ($changedFields === []) {
                    return $lockedWorkspace;
                }

                $lockedWorkspace->save();

                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.updated',
                    (int) $lockedWorkspace->getKey(),
                    ['changed_fields' => $changedFields],
                );

                return $lockedWorkspace->refresh();
            });
        } catch (QueryException $exception) {
            $mysqlCode = $exception->errorInfo[1] ?? null;
            $sqlState = $exception->errorInfo[0] ?? null;

            if ($mysqlCode === 1062 || $sqlState === '23505') {
                throw ValidationException::withMessages([
                    'name' => 'فضای کاری دیگری با این نام وجود دارد.',
                ]);
            }

            throw $exception;
        }
    }

    private function makeSlug(string $name): string
    {
        $slug = Str::slug($name);

        if ($slug === '') {
            $slug = preg_replace('/[^\p{Arabic}\p{L}\p{N}]+/u', '-', $name);
            $slug = trim($slug ?? '', '-');
        }

        if ($slug === '') {
            throw ValidationException::withMessages([
                'name' => 'نام فضای کاری معتبر نیست.',
            ]);
        }

        return $slug;
    }
}
