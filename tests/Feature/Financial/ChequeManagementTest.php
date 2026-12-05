<?php

namespace Tests\Feature\Financial;

use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChequeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_a_scoped_cheque_book_and_view_the_cheque_register(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-01',
                'series' => 'الف',
                'first_number' => 100,
                'last_number' => 109,
            ],
        );

        $this->assertDatabaseHas('financial_cheque_books', [
            'id' => $bookId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'financial_account_id' => $account->id,
            'next_number' => 100,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.cheques.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/index')
                ->where('workspace.id', $workspace->id)
                ->where('canManage', true)
                ->has('books', 1)
                ->where('books.0.id', $bookId)
                ->where('books.0.financial_account_id', $account->id)
            );
    }

    public function test_cheque_book_cannot_reference_another_workspaces_branch(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createChequeWorkspace('فضای چک اول');
        [, , , $foreignBranch] = $this->createChequeWorkspace('فضای چک دوم');
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ChequeManagementService::class)->createBook(
                (int) $workspace->getKey(),
                $owner,
                [
                    'financial_account_id' => $account->id,
                    'branch_id' => $foreignBranch->id,
                    'bank_name' => 'بانک آزمایشی',
                    'account_reference' => 'ACCT-FOREIGN',
                    'first_number' => 1,
                    'last_number' => 10,
                ],
            );

            $this->fail('A cheque book must not reference another Workspace branch.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_cheque_books', 0);
    }

    public function test_cheque_event_history_is_append_only(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-02',
                'first_number' => 10,
                'last_number' => 19,
            ],
        );

        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => null,
            'financial_account_id' => $account->id,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-100',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری آزمایشی',
            'amount' => '100.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => null,
            'due_date' => now()->toDateString(),
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cheque-event-test-100',
            'payload_hash' => hash('sha256', 'cheque-event-test-100'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chequeId = (int) DB::table('financial_cheques')->where('cheque_number', 'IN-100')->value('id');

        DB::table('financial_cheque_events')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'cheque_id' => $chequeId,
            'from_status' => null,
            'to_status' => 'registered',
            'event_key' => 'registered',
            'note' => null,
            'actor_user_id' => $owner->id,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->update(['note' => 'tampered']);
            $this->fail('Cheque event history must not be mutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_cheque_events', [
                'cheque_id' => $chequeId,
                'event_key' => 'registered',
                'note' => null,
            ]);
        }

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->delete();
            $this->fail('Cheque event history must not be deletable.');
        } catch (QueryException) {
            $this->assertDatabaseCount('financial_cheque_events', 1);
        }

        $this->assertDatabaseHas('financial_cheque_books', ['id' => $bookId]);
    }

    private function createChequeWorkspace(string $name = 'فضای چک'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'CHQ',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی چک',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }
}
