<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_industries', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 160);
            $table->string('name_fa', 160);
            $table->text('description')->nullable();
            $table->json('audience')->nullable();
            $table->json('pain_points')->nullable();
            $table->json('value_proposition')->nullable();
            $table->json('capabilities')->nullable();
            $table->json('agent_scenarios')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('growth_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('industry_id')->nullable()->constrained('growth_industries')->nullOnDelete();
            $table->string('name', 180);
            $table->string('slug', 180)->unique();
            $table->string('objective', 80);
            $table->string('channel', 80)->index();
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedBigInteger('budget_minor')->nullable();
            $table->char('currency', 3)->default('IRR');
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 180)->nullable();
            $table->string('utm_term', 180)->nullable();
            $table->string('utm_content', 180)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('growth_landing_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('industry_id')->constrained('growth_industries')->cascadeOnDelete();
            $table->string('slug', 180)->unique();
            $table->string('title', 180);
            $table->string('meta_title', 180)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->json('sections');
            $table->string('status', 24)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['industry_id', 'status']);
        });

        Schema::create('growth_leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('industry_id')->nullable()->constrained('growth_industries')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('growth_campaigns')->nullOnDelete();
            $table->string('name', 160);
            $table->string('email', 190)->nullable()->index();
            $table->string('phone', 40)->nullable()->index();
            $table->string('company', 180)->nullable();
            $table->string('source', 80)->default('manual')->index();
            $table->string('stage', 32)->default('new')->index();
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('status', 24)->default('open')->index();
            $table->string('lost_reason', 500)->nullable();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->json('attribution')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stage', 'status', 'updated_at']);
            $table->index(['industry_id', 'created_at']);
        });

        Schema::create('growth_lead_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('growth_leads')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 48)->index();
            $table->string('from_stage', 32)->nullable();
            $table->string('to_stage', 32)->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['lead_id', 'created_at']);
        });

        Schema::create('growth_lead_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('growth_leads')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['lead_id', 'created_at']);
        });

        Schema::create('growth_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_uuid')->nullable()->unique();
            $table->string('event_name', 100)->index();
            $table->string('visitor_key', 64)->nullable()->index();
            $table->string('session_key', 64)->nullable()->index();
            $table->foreignId('industry_id')->nullable()->constrained('growth_industries')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('growth_campaigns')->nullOnDelete();
            $table->string('page_path', 500)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->json('utm')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
            $table->index(['event_name', 'occurred_at']);
            $table->index(['campaign_id', 'occurred_at']);
        });

        Schema::create('growth_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('growth_leads')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('growth_campaigns')->nullOnDelete();
            $table->string('conversion_type', 64)->index();
            $table->unsignedBigInteger('value_minor')->nullable();
            $table->char('currency', 3)->default('IRR');
            $table->timestamp('converted_at')->index();
            $table->json('attribution')->nullable();
            $table->timestamps();
            $table->index(['conversion_type', 'converted_at']);
        });

        Schema::create('growth_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 120)->index();
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('request_id', 100)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_audit_logs');
        Schema::dropIfExists('growth_conversions');
        Schema::dropIfExists('growth_tracking_events');
        Schema::dropIfExists('growth_lead_notes');
        Schema::dropIfExists('growth_lead_activities');
        Schema::dropIfExists('growth_leads');
        Schema::dropIfExists('growth_landing_pages');
        Schema::dropIfExists('growth_campaigns');
        Schema::dropIfExists('growth_industries');
    }
};
