
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');

            $table->string('name');
            $table->string('legal_name')->nullable();

            $table->string('business_type', 50);

            $table->string('registration_number')->nullable();
            $table->string('tax_id')->nullable();

            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('website')->nullable();

            $table->string('country_code', 2)->default('IR');
            $table->string('province')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->string('postal_code', 20)->nullable();

            $table->string('timezone', 64)->default('Asia/Tehran');
            $table->string('currency', 3)->default('IRR');

            $table->string('status', 30)->default('active');

            $table->timestamps();

            // هر Workspace فقط یک Organization دارد.
           $table->unique('workspace_id');
           $table->unique(['tenant_id', 'id']);

            // جلوگیری از اتصال Organization به Workspace متعلق به Tenant دیگر.
            $table->foreign(['tenant_id', 'workspace_id'])
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->index(['tenant_id', 'business_type']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
