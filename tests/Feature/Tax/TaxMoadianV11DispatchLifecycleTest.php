<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tax\ClaimTaxInvoiceOutboxDispatch;
use App\Services\Tax\CreateTaxInvoiceLifecycleRevision;
use App\Services\Tax\MarkTaxInvoiceAttemptDispatched;
use App\Services\Tax\RecordTaxInvoiceAttemptInquiry;
use App\Services\Tax\RecordTaxInvoiceAttemptReceipt;
use App\Services\Tax\RecordTaxInvoiceDispatchFailure;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * Covers durable dispatch attempts and safe lifecycle state transitions.
 */
class TaxMoadianV11DispatchLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Moadian dispatch lifecycle'],
            ['name' => 'Moadian dispatch lifecycle organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function outbox(Workspace $workspace, User $owner, string $uid, string $status = 'awaiting_provider', array $payload = []): int
    {
        $json = json_encode($payload ?: ['snapshot_schema' => 'lenya.tax_invoice_snapshot.v1'], JSON_THROW_ON_ERROR);

        return (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => null,
            'source_type' => 'sale_order',
            'source_id' => 1,
            'invoice_uid' => $uid,
            'idempotency_key' => 'dispatch-lifecycle-'.$uid,
            'payload_ciphertext' => Crypt::encryptString($json),
            'payload_hash' => hash('sha256', $json),
            'status' => $status,
            'provider_key' => $status === 'accepted' ? 'self-tsp-v1.1' : 'unconfigured',
            'provider_tracking_id' => null,
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_dispatch_claim_is_exclusive_and_expired_lease_is_recoverable(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, '10101010-1010-4010-8010-101010101010');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);

        $service = app(ClaimTaxInvoiceOutboxDispatch::class);
        $first = $service->execute($workspace, $id);

        $this->assertSame('claimed', $first['status']);
        $this->assertSame(1, $first['attempt_number']);
        try {
            $service->execute($workspace, $id);
            $this->fail('A second worker must not claim an active lease.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        DB::table('tax_invoice_outbox')->where('id', $id)->update([
            'dispatch_locked_until' => now()->subSecond(),
        ]);
        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $first['attempt_uuid'])
            ->update(['lease_expires_at' => now()->subSecond()]);

        $recovered = $service->execute($workspace, $id);
        $this->assertSame('retry_scheduled', $recovered['status']);
        $this->assertSame('lease_expired', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $first['attempt_uuid'])->value('status'));

        $this->travel(31)->seconds();
        $second = $service->execute($workspace, $id);
        $this->assertSame(2, $second['attempt_number']);
    }

    public function test_expired_lease_after_dispatch_started_is_quarantined_not_retried(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, '11111111-1111-4111-8111-111111111111');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $service = app(ClaimTaxInvoiceOutboxDispatch::class);
        $claim = $service->execute($workspace, $id);

        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'dispatching']);
        DB::table('tax_invoice_outbox')->where('id', $id)->update([
            'dispatch_locked_until' => now()->subSecond(),
        ]);

        $result = $service->execute($workspace, $id);

        $this->assertSame('reconciliation_required', $result['status']);
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_outbox')->where('id', $id)->value('status'));
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));
    }

    public function test_receipt_and_final_inquiry_are_bound_to_the_exact_attempt(): void
    {
        [$owner, , $workspace] = $this->business();
        $invoiceUid = '13131313-1313-4131-8131-131313131313';
        $providerReference = '14141414-1414-4141-8141-141414141414';
        $confirmationReference = '15151515-1515-4151-8151-151515151515';
        $id = $this->outbox($workspace, $owner, $invoiceUid);
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $id);

        app(MarkTaxInvoiceAttemptDispatched::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'a1a1a1a1-a1a1-41a1-81a1-a1a1a1a1a1a1',
            hash('sha256', 'request-body'),
        );
        app(RecordTaxInvoiceAttemptReceipt::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            $invoiceUid,
            $providerReference,
            'a1a1a1a1-a1a1-41a1-81a1-a1a1a1a1a1a1',
        );

        $this->assertSame('queued', DB::table('tax_invoice_outbox')->where('id', $id)->value('status'));
        $this->assertSame('succeeded', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));

        app(RecordTaxInvoiceAttemptInquiry::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $providerReference,
            'SUCCESS',
            $confirmationReference,
        );

        $this->assertSame('accepted', DB::table('tax_invoice_outbox')->where('id', $id)->value('status'));
        $this->assertSame('provider_accepted', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));
        $this->assertSame($confirmationReference, DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('provider_confirmation_reference_id'));
    }

    public function test_dispatch_failure_schedules_exponential_retry_and_releases_lease(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, '20202020-2020-4020-8020-202020202020');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $id);

        $result = app(RecordTaxInvoiceDispatchFailure::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'provider_rate_limited',
            'Provider returned a retryable rate limit response',
            true,
        );

        $this->assertSame('retry_scheduled', $result['status']);
        $this->assertNotNull($result['next_attempt_at']);
        $this->assertSame('retry_scheduled', DB::table('tax_invoice_outbox')->where('id', $id)->value('status'));
        $this->assertNull(DB::table('tax_invoice_outbox')->where('id', $id)->value('dispatch_lease_token'));
        $this->assertSame('failed', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));
    }

    public function test_ambiguous_network_timeout_after_dispatch_is_quarantined(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, '12121212-1212-4121-8121-121212121212');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $id);
        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'dispatching']);

        $result = app(RecordTaxInvoiceDispatchFailure::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'network_timeout',
            'Connection timed out after request dispatch',
            true,
        );

        $this->assertSame('reconciliation_required', $result['status']);
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_outbox')->where('id', $id)->value('status'));
        $this->assertSame('reconciliation_required', DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])->value('status'));
        $this->assertNull(DB::table('tax_invoice_outbox')->where('id', $id)->value('next_attempt_at'));
    }

    public function test_http_suffixed_ambiguous_provider_failure_is_quarantined_not_dead_lettered(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, 'a6a6a6a6-a6a6-46a6-86a6-a6a6a6a6a6a6');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $id);

        DB::table('tax_invoice_submission_attempts')->where('attempt_uuid', $claim['attempt_uuid'])
            ->update(['status' => 'dispatching']);

        $result = app(RecordTaxInvoiceDispatchFailure::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'provider_response_ambiguous_http_0',
            'Provider request outcome could not be established',
            false,
        );

        $submission = DB::table('tax_invoice_outbox')->where('id', $id)->first();
        $attempt = DB::table('tax_invoice_submission_attempts')
            ->where('attempt_uuid', $claim['attempt_uuid'])
            ->first();

        $this->assertSame('reconciliation_required', $result['status']);
        $this->assertSame('reconciliation_required', $submission->status);
        $this->assertNull($submission->dead_lettered_at);
        $this->assertSame('reconciliation_required', $attempt->status);
        $this->assertNull($attempt->next_retry_at);
    }

    public function test_lifecycle_draft_backfills_tax_id_for_an_accepted_legacy_parent(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'A111220E1B9155CB1F18C7';
        $childTaxId = 'B111220E1B9155CB1F18C7';
        $parentSnapshot = [
            'snapshot_schema' => 'lenya.tax_invoice_provider.v1',
            'provider_invoice' => [
                'header' => [
                    'taxid' => $originalTaxId,
                    'tins' => '1234567890',
                    'indatim' => '1796668200000',
                    'inty' => '1',
                    'inp' => '1',
                    'ins' => '1',
                    'tob' => '2',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'am' => '2',
                    'mu' => 'H87',
                    'fee' => '1000.00',
                    'vra' => '0',
                ]],
            ],
            'invoice_schema_version' => 'RC_IITP.IS_V7.9',
            'provenance' => [
                'official_schema_verified' => true,
                'external_submission_performed' => true,
            ],
        ];
        $parentId = $this->outbox(
            $workspace,
            $owner,
            '31313131-3131-4131-8131-313131313131',
            'accepted',
            $parentSnapshot,
        );
        DB::table('tax_invoice_outbox')->where('id', $parentId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '41414141-4141-4141-8141-414141414141',
            'provider_tax_id' => null,
        ]);

        $revisionId = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $parentId,
            'correction',
            $originalTaxId,
            '51515151-5151-4151-8151-515151515151',
            'legacy-parent-correction-0001',
            [
                'header' => [
                    'taxid' => $childTaxId,
                    'irtaxid' => $originalTaxId,
                    'ins' => '2',
                    'indatim' => '1796668200001',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'am' => '2',
                    'mu' => 'H87',
                    'fee' => '1000.00',
                    'vra' => '0',
                ]],
            ],
        );

        $parent = DB::table('tax_invoice_outbox')->where('id', $parentId)->first();
        $revision = DB::table('tax_invoice_outbox')->where('id', $revisionId)->first();

        $this->assertSame($originalTaxId, $parent->provider_tax_id);
        $this->assertSame($childTaxId, $revision->provider_tax_id);
        $this->assertSame(1, DB::table('tax_invoice_outbox_events')
            ->where('submission_id', $parentId)
            ->where('event_key', 'provider_tax_id_backfilled_from_accepted_invoice')
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('subject_type', 'tax_invoice_outbox')
            ->where('subject_id', $parentId)
            ->where('event_key', 'tax_invoice.outbox.provider_tax_id_backfilled')
            ->count());
    }

    public function test_lifecycle_draft_does_not_backfill_a_tax_id_already_reserved_by_another_invoice(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'A222220E1B9155CB1F18C7';
        $parentSnapshot = [
            'provider_invoice' => [
                'header' => [
                    'taxid' => $originalTaxId,
                    'tins' => '1234567890',
                    'indatim' => '1796668200000',
                    'ins' => '1',
                    'inty' => '1',
                    'inp' => '1',
                    'tob' => '2',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'am' => '2',
                    'fee' => '1000.00',
                    'vra' => '0',
                ]],
            ],
            'provenance' => [
                'official_schema_verified' => true,
                'external_submission_performed' => true,
            ],
        ];
        $parentId = $this->outbox(
            $workspace,
            $owner,
            '61616161-6161-4161-8161-616161616161',
            'accepted',
            $parentSnapshot,
        );
        $reservedId = $this->outbox(
            $workspace,
            $owner,
            '71717171-7171-4171-8171-717171717171',
        );
        DB::table('tax_invoice_outbox')->where('id', $parentId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '81818181-8181-4181-8181-818181818181',
        ]);
        DB::table('tax_invoice_outbox')->where('id', $reservedId)->update([
            'provider_tax_id' => $originalTaxId,
        ]);

        $this->expectException(ValidationException::class);

        app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $parentId,
            'correction',
            $originalTaxId,
            '91919191-9191-4191-8191-919191919191',
            'legacy-parent-collision-0001',
            [
                'header' => [
                    'taxid' => 'A333220E1B9155CB1F18C7',
                    'irtaxid' => $originalTaxId,
                    'ins' => '2',
                    'indatim' => '1796668200001',
                ],
                'body' => [[
                    'sstid' => '1234567890123',
                    'am' => '2',
                    'fee' => '1000.00',
                    'vra' => '0',
                ]],
            ],
        );
    }

    public function test_lifecycle_revision_requires_accepted_original_and_links_new_tax_id(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'A111220E1B9155CB1F18C7';
        $childTaxId = 'B222220E1B9155CB1F18C7';
        $originalId = $this->outbox($workspace, $owner, '30303030-3030-4030-8030-303030303030', 'accepted', [
            'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ]);
        DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '40404040-4040-4040-8040-404040404040',
        ]);

        $revisionId = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'correction',
            $originalTaxId,
            '50505050-5050-4050-8050-505050505050',
            'lifecycle-correction-0001',
            [
                'header' => [
                    'ins' => '2',
                    'taxid' => $childTaxId,
                    'irtaxid' => $originalTaxId,
                    'indatim' => '1796668200001',
                ],
                'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
            ],
        );

        $revision = DB::table('tax_invoice_outbox')->where('id', $revisionId)->first();
        $this->assertSame('correction', $revision->lifecycle_kind);
        $this->assertSame('2', $revision->official_subject_code);
        $this->assertSame($originalId, (int) $revision->related_submission_id);
        $this->assertSame('awaiting_provider', $revision->status);
        $this->assertSame('unconfigured', $revision->provider_key);

        $snapshot = json_decode(Crypt::decryptString($revision->payload_ciphertext), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($childTaxId, $snapshot['provider_invoice']['header']['taxid']);
        $this->assertSame($originalTaxId, $snapshot['provider_invoice']['header']['irtaxid']);
        $this->assertSame('RC_IITP.IS_V7.9', $snapshot['invoice_schema_version']);
        $this->assertFalse($snapshot['provenance']['official_schema_verified']);
    }

    public function test_lifecycle_revision_rejects_a_mismatched_parent_tax_id_reference(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'C333220E1B9155CB1F18C7';
        $originalId = $this->outbox($workspace, $owner, '60606060-6060-4060-8060-606060606060', 'accepted', [
            'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ]);
        DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '70707070-7070-4070-8070-707070707070',
        ]);

        $this->expectException(ValidationException::class);
        app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'return',
            $originalTaxId,
            '80808080-8080-4080-8080-808080808080',
            'lifecycle-return-0001',
            [
                'header' => [
                    'ins' => '4',
                    'taxid' => 'D444220E1B9155CB1F18C7',
                    'irtaxid' => 'E555220E1B9155CB1F18C7',
                ],
                'body' => [['sstid' => '123', 'am' => '1', 'vra' => '9']],
            ],
        );
    }

    public function test_correction_cancellation_and_return_create_parent_linked_revisions(): void
    {
        [$owner, , $workspace] = $this->business();
        $fixtures = [
            ['correction', '2', '92929292-9292-4292-8292-929292929292', 'A666220E1B9155CB1F18C7', 'B666220E1B9155CB1F18C7', '2'],
            ['cancellation', '3', '93939393-9393-4393-8393-939393939393', 'A777220E1B9155CB1F18C7', 'B777220E1B9155CB1F18C7', '2'],
            ['return', '4', '94949494-9494-4494-8494-949494949494', 'A888220E1B9155CB1F18C7', 'B888220E1B9155CB1F18C7', '1'],
        ];

        foreach ($fixtures as $index => [$kind, $subject, $uid, $originalTaxId, $childTaxId, $revisionQuantity]) {
            $originalId = $this->outbox($workspace, $owner, sprintf('%08d-9090-4090-8090-%012d', 90 + $index, 90 + $index), 'accepted', [
                'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
                'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
            ]);
            DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
                'confirmed_at' => now(),
                'provider_confirmation_reference_id' => sprintf('%08d-9191-4191-8191-%012d', 91 + $index, 91 + $index),
            ]);

            $id = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
                $workspace,
                $owner,
                $originalId,
                $kind,
                $originalTaxId,
                $uid,
                'lifecycle-'.$kind.'-verified-0001',
                [
                    'header' => [
                        'ins' => $subject,
                        'taxid' => $childTaxId,
                        'irtaxid' => $originalTaxId,
                        'indatim' => '1796668200001',
                    ],
                    'body' => [['sstid' => '123', 'am' => $revisionQuantity, 'vra' => '9']],
                ],
            );

            $revision = DB::table('tax_invoice_outbox')->where('id', $id)->first();
            $this->assertSame($kind, $revision->lifecycle_kind);
            $this->assertSame($subject, $revision->official_subject_code);
            $this->assertSame($originalId, (int) $revision->related_submission_id);
            $this->assertSame('awaiting_provider', $revision->status);
            $this->assertNull($revision->provider_schema_verified_at);

            $storedSnapshot = json_decode(Crypt::decryptString($revision->payload_ciphertext), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame($originalTaxId, $storedSnapshot['provider_invoice']['header']['irtaxid']);
            $this->assertSame($childTaxId, $storedSnapshot['provider_invoice']['header']['taxid']);
            $this->assertSame('1796668200001', (string) $storedSnapshot['provider_invoice']['header']['indatim']);
            $this->assertFalse($storedSnapshot['provenance']['official_schema_verified']);

            if ($kind === 'cancellation') {
                $this->assertSame('2', (string) $storedSnapshot['provider_invoice']['body'][0]['am']);
            }
        }
    }

    public function test_lifecycle_revision_rejects_reuse_of_parent_tax_id_as_child_tax_id(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'F999220E1B9155CB1F18C7';
        $originalId = $this->outbox($workspace, $owner, '95959595-9595-4595-8595-959595959595', 'accepted', [
            'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ]);
        DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '96969696-9696-4696-8696-969696969696',
        ]);

        $this->expectException(ValidationException::class);
        app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'correction',
            $originalTaxId,
            '97979797-9797-4797-8797-979797979797',
            'lifecycle-child-tax-id-mismatch-0001',
            [
                'header' => [
                    'ins' => '2',
                    'taxid' => $originalTaxId,
                    'irtaxid' => $originalTaxId,
                ],
                'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
            ],
        );
    }

    public function test_lifecycle_idempotency_is_stable_when_issue_time_is_generated_by_the_server(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'A999220E1B9155CB1F18C7';
        $originalId = $this->outbox($workspace, $owner, '98989898-9898-4898-8898-989898989898', 'accepted', [
            'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ]);
        DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '97979797-9797-4797-8797-979797979797',
        ]);
        $payload = [
            'header' => [
                'taxid' => 'B999220E1B9155CB1F18C7',
                'irtaxid' => $originalTaxId,
                'ins' => '2',
            ],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ];

        $firstId = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'correction',
            $originalTaxId,
            '98989898-9898-4898-8898-989898989899',
            'lifecycle-idempotency-stable-0001',
            $payload,
        );

        $this->travel(2)->seconds();

        $secondId = app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'correction',
            $originalTaxId,
            '98989898-9898-4898-8898-989898989899',
            'lifecycle-idempotency-stable-0001',
            $payload,
        );

        $this->assertSame($firstId, $secondId);
        $this->assertSame(1, DB::table('tax_invoice_outbox')
            ->where('related_submission_id', $originalId)
            ->where('idempotency_key', 'lifecycle-idempotency-stable-0001')
            ->count());
    }

    public function test_full_return_is_rejected_and_must_use_cancellation(): void
    {
        [$owner, , $workspace] = $this->business();
        $originalTaxId = 'C999220E1B9155CB1F18C7';
        $originalId = $this->outbox($workspace, $owner, '98989898-9898-4898-8898-989898989897', 'accepted', [
            'header' => ['taxid' => $originalTaxId, 'tins' => '1234567890', 'indatim' => '1796668200000'],
            'body' => [['sstid' => '123', 'am' => '2', 'vra' => '9']],
        ]);
        DB::table('tax_invoice_outbox')->where('id', $originalId)->update([
            'confirmed_at' => now(),
            'provider_confirmation_reference_id' => '97979797-9797-4797-8797-979797979796',
        ]);

        $this->expectException(ValidationException::class);
        app(CreateTaxInvoiceLifecycleRevision::class)->execute(
            $workspace,
            $owner,
            $originalId,
            'return',
            $originalTaxId,
            '98989898-9898-4898-8898-989898989896',
            'lifecycle-full-return-0001',
            [
                'header' => [
                    'taxid' => 'D999220E1B9155CB1F18C7',
                    'irtaxid' => $originalTaxId,
                    'ins' => '4',
                ],
                'body' => [['sstid' => '123', 'am' => '0', 'vra' => '9']],
            ],
        );
    }

    public function test_receipt_rejects_a_trace_id_different_from_the_persisted_request(): void
    {
        [$owner, , $workspace] = $this->business();
        $id = $this->outbox($workspace, $owner, 'a2a2a2a2-a2a2-42a2-82a2-a2a2a2a2a2a2');
        config(['tax.self_tsp.enabled' => true, 'tax.self_tsp.protocol_approved' => true]);
        $claim = app(ClaimTaxInvoiceOutboxDispatch::class)->execute($workspace, $id);
        $traceId = 'a3a3a3a3-a3a3-43a3-83a3-a3a3a3a3a3a3';

        app(MarkTaxInvoiceAttemptDispatched::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            $traceId,
            hash('sha256', 'trace-bound-request'),
        );

        $this->expectException(RuntimeException::class);
        app(RecordTaxInvoiceAttemptReceipt::class)->execute(
            $workspace,
            $claim['attempt_uuid'],
            $claim['lease_token'],
            'a2a2a2a2-a2a2-42a2-82a2-a2a2a2a2a2a2',
            'a4a4a4a4-a4a4-44a4-84a4-a4a4a4a4a4a4',
            'a5a5a5a5-a5a5-45a5-85a5-a5a5a5a5a5a5',
        );
    }
}
