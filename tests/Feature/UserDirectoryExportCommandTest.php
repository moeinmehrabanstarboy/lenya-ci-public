<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserDirectoryExportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_exports_user_emails_and_scoped_roles_without_password_hashes(): void
    {
        $admin = User::factory()->create([
            'name' => '=SUM(1,1)',
            'email' => 'platform-admin@example.test',
        ]);
        $member = User::factory()->create([
            'name' => 'Workspace Member',
            'email' => 'member@example.test',
        ]);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Export Test Tenant',
            'created_by' => $admin->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $admin->getKey(),
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $exitCode = Artisan::call('lenya:export-users');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('2 accounts', $output);
        $this->assertStringContainsString('passwords are not included', strtolower($output));

        preg_match('/Export file:\s*(.+)/', $output, $matches);
        $this->assertNotEmpty($matches[1] ?? null, $output);

        $exportPath = base_path(trim($matches[1]));

        try {
            $this->assertFileExists($exportPath);
            $contents = file_get_contents($exportPath);

            $this->assertIsString($contents);
            $this->assertStringContainsString('platform-admin@example.test', $contents);
            $this->assertStringContainsString('member@example.test', $contents);
            $this->assertStringContainsString('platform_admin', $contents);
            $this->assertStringContainsString('standard_user', $contents);
            $this->assertStringContainsString('Export Test Tenant [owner]', $contents);
            $this->assertStringContainsString('Not exportable', $contents);
            $this->assertStringContainsString('"\'=SUM(1,1)"', $contents);
            $this->assertStringNotContainsString($admin->password, $contents);
            $this->assertStringNotContainsString($member->password, $contents);
            $this->assertStringNotContainsString('two_factor_secret', $contents);
        } finally {
            if (isset($exportPath) && is_file($exportPath)) {
                @unlink($exportPath);
                @rmdir(dirname($exportPath));
            }
        }
    }
}
