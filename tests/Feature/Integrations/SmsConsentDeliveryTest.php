<?php

namespace Tests\\Feature\\Integrations;

use App\\Models\\Plan;
use App\\Models\\User;
use App\\Services\\Integrations\\SmsProvider;
use App\\Services\\Integrations\\SmsService;
use App\\Services\\Operations\\SharedOperationsService;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Services\\Workspaces\\CreateBusinessWorkspace;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Queue;
use Illuminate\\Support\\Str;
use Mockery;
use Tests\\TestCase;

final class SmsConsentDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function queuedMessage(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'SMS consent delivery'],
            ['name' => 'SMS consent delivery organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        config(['services.sms.enabled' => true]);

        DB::table('sms_workspace_settings')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sender_id' => 'LENYA',
            'enabled' => true,
            'transactional_enabled' => true,
            'marketing_enabled' => true,
            'daily_message_limit' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'SMS consent party',
                'type' => 'customer',
                'phone' => '+989120000000',
            ],
        );

        $sms = app(SmsService::class);
        $sms->recordConsent($workspace->getKey(), $partyId, $owner, 'transactional', 'granted');

        $messageId = $sms->queueMessage(
            $workspace->getKey(),
            $partyId,
            $owner,
            'transactional',
            'پیام آزمایشی',
            'sms-consent-'.Str::uuid(),
        );

        return [$owner, $tenant, $workspace, $partyId, $messageId, $sms];
    }

    public function test_revoked_consent_after_queueing_suppresses_delivery(): void
    {
        Queue::fake();

        $provider = Mockery::mock(SmsProvider::class);
        $provider->shouldNotReceive('send');
        $this->app->instance(SmsProvider::class, $provider);

        [$owner, $tenant, $workspace, $partyId, $messageId, $sms] = $this->queuedMessage();

        $sms->recordConsent($workspace->getKey(), $partyId, $owner, 'transactional', 'revoked');

        $sms->deliver($messageId);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'failed',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'sms.message.suppressed',
            'subject_id' => $messageId,
        ]);
    }

    public function test_latest_granted_consent_allows_delivery_after_an_earlier_revocation(): void
    {
        Queue::fake();

        $provider = Mockery::mock(SmsProvider::class);
        $provider->shouldReceive('send')
            ->once()
            ->with(
                '+989120000000',
                'LENYA',
                'پیام آزمایشی',
                Mockery::type('string'),
            )
            ->andReturn([
                'provider_message_id' => 'sms-consent-provider-'.Str::uuid(),
                'status_code' => 200,
            ]);
        $this->app->instance(SmsProvider::class, $provider);

        [$owner, $tenant, $workspace, $partyId, $messageId, $sms] = $this->queuedMessage();

        $sms->recordConsent($workspace->getKey(), $partyId, $owner, 'transactional', 'revoked');
        $sms->recordConsent($workspace->getKey(), $partyId, $owner, 'transactional', 'granted');

        $sms->deliver($messageId);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'sent',
            'provider_status_code' => 200,
        ]);
    }
}
