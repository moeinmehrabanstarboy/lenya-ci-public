<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ExportLocalUserDirectory extends Command
{
    protected $signature = 'lenya:export-users';

    protected $description = 'Export the local user directory and scoped roles to a private CSV file';

    /**
     * Exporting the full user directory is deliberately limited to local copies.
     * Passwords are one-way hashes and are never exported.
     */
    public function handle(): int
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->error('User-directory exports are restricted to local/testing environments.');

            return self::FAILURE;
        }

        $requiredTables = [
            'users',
            'tenants',
            'tenant_user',
            'workspaces',
            'workspace_user',
            'branches',
            'branch_memberships',
        ];
        $missingTables = array_values(array_filter(
            $requiredTables,
            static fn (string $table): bool => ! Schema::hasTable($table),
        ));

        if ($missingTables !== []) {
            $this->error('The local database is missing required tables. Run php artisan migrate first.');
            $this->line('Missing tables: '.implode(', ', $missingTables));

            return self::FAILURE;
        }

        $directory = storage_path('app/private/exports');

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            $this->error('The private export directory could not be created.');

            return self::FAILURE;
        }

        if (! is_writable($directory)) {
            $this->error('The private export directory is not writable.');

            return self::FAILURE;
        }

        $path = $directory.DIRECTORY_SEPARATOR.'users-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.csv';
        $handle = @fopen($path, 'xb');

        if (! is_resource($handle)) {
            $this->error('A new private export file could not be created.');

            return self::FAILURE;
        }

        $exportedCount = 0;
        $platformAdminIds = array_values(array_unique(array_map(
            'intval',
            (array) config('growth.platform_admin_ids', []),
        )));

        try {
            // Excel-friendly UTF-8 while keeping all values safely CSV-escaped.
            if (fwrite($handle, "\xEF\xBB\xBF") === false) {
                throw new \RuntimeException('The CSV header could not be written.');
            }

            $header = [
                'user_id',
                'name',
                'email',
                'email_verified',
                'created_at',
                'platform_role',
                'tenant_roles',
                'workspace_roles',
                'branch_roles',
                'password_status',
            ];

            if (fputcsv($handle, $header, ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('The CSV header could not be written.');
            }

            User::query()
                ->select(['id', 'name', 'email', 'email_verified_at', 'created_at'])
                ->orderBy('id')
                ->chunkById(250, function ($users) use (
                    $handle,
                    $platformAdminIds,
                    &$exportedCount,
                ): void {
                    $ids = $users->modelKeys();
                    $roleIndex = [];

                    foreach ($ids as $id) {
                        $roleIndex[(int) $id] = [
                            'tenants' => [],
                            'workspaces' => [],
                            'branches' => [],
                        ];
                    }

                    $tenantRows = DB::table('tenant_user')
                        ->join('tenants', 'tenants.id', '=', 'tenant_user.tenant_id')
                        ->whereIn('tenant_user.user_id', $ids)
                        ->orderBy('tenant_user.user_id')
                        ->orderBy('tenant_user.tenant_id')
                        ->get([
                            'tenant_user.user_id',
                            'tenant_user.role',
                            'tenants.name as tenant_name',
                        ]);

                    foreach ($tenantRows as $row) {
                        $userId = (int) $row->user_id;
                        $roleIndex[$userId]['tenants'][] = trim((string) $row->tenant_name)
                            .' ['.trim((string) $row->role).']';
                    }

                    $personalOwners = DB::table('tenants')
                        ->whereIn('personal_owner_id', $ids)
                        ->orderBy('personal_owner_id')
                        ->get(['personal_owner_id', 'name']);

                    foreach ($personalOwners as $row) {
                        $userId = (int) $row->personal_owner_id;
                        $roleIndex[$userId]['tenants'][] = trim((string) $row->name).' [personal_owner]';
                    }

                    $workspaceRows = DB::table('workspace_user')
                        ->join('workspaces', 'workspaces.id', '=', 'workspace_user.workspace_id')
                        ->whereIn('workspace_user.user_id', $ids)
                        ->orderBy('workspace_user.user_id')
                        ->orderBy('workspace_user.workspace_id')
                        ->get([
                            'workspace_user.user_id',
                            'workspace_user.role',
                            'workspace_user.status',
                            'workspaces.name as workspace_name',
                        ]);

                    foreach ($workspaceRows as $row) {
                        $userId = (int) $row->user_id;
                        $roleIndex[$userId]['workspaces'][] = trim((string) $row->workspace_name)
                            .' ['.trim((string) $row->role).'; '.trim((string) $row->status).']';
                    }

                    $branchRows = DB::table('branch_memberships')
                        ->join('branches', 'branches.id', '=', 'branch_memberships.branch_id')
                        ->whereIn('branch_memberships.user_id', $ids)
                        ->orderBy('branch_memberships.user_id')
                        ->orderBy('branch_memberships.branch_id')
                        ->get([
                            'branch_memberships.user_id',
                            'branch_memberships.role',
                            'branch_memberships.status',
                            'branches.name as branch_name',
                        ]);

                    foreach ($branchRows as $row) {
                        $userId = (int) $row->user_id;
                        $roleIndex[$userId]['branches'][] = trim((string) $row->branch_name)
                            .' ['.trim((string) $row->role).'; '.trim((string) $row->status).']';
                    }

                    foreach ($users as $user) {
                        $userId = (int) $user->getKey();
                        $roles = $roleIndex[$userId] ?? [
                            'tenants' => [],
                            'workspaces' => [],
                            'branches' => [],
                        ];

                        $values = [
                            (string) $userId,
                            (string) $user->name,
                            (string) $user->email,
                            $user->email_verified_at ? 'verified' : 'unverified',
                            $user->created_at?->toIso8601String() ?? '',
                            in_array($userId, $platformAdminIds, true) ? 'platform_admin' : 'standard_user',
                            implode(' | ', $roles['tenants']),
                            implode(' | ', $roles['workspaces']),
                            implode(' | ', $roles['branches']),
                            'Not exportable: the stored password is a one-way hash.',
                        ];

                        $values = array_map(
                            [self::class, 'safeCsvCell'],
                            $values,
                        );

                        if (fputcsv($handle, $values, ',', '"', '', "\r\n") === false) {
                            throw new \RuntimeException('A user row could not be written to the CSV file.');
                        }

                        $exportedCount++;
                    }
                });

            if (! fflush($handle)) {
                throw new \RuntimeException('The CSV file could not be flushed to disk.');
            }
        } catch (Throwable $exception) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            @unlink($path);
            report($exception);
            $this->error('The user directory could not be exported. No partial file was kept.');

            return self::FAILURE;
        }

        fclose($handle);
        @chmod($path, 0600);

        $relativePath = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
        $this->info("User export completed: {$exportedCount} accounts.");
        $this->line('Export file: '.$relativePath);
        $this->line('The CSV includes platform, tenant, workspace and branch roles.');
        $this->warn('Passwords are not included. Existing passwords cannot be recovered from their one-way hashes.');
        $this->comment('The file is stored under storage/app/private/exports and should be kept out of shared/public folders.');

        return self::SUCCESS;
    }

    private static function safeCsvCell(string $value): string
    {
        // Prevent spreadsheet formula execution for untrusted names and labels.
        if (preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
