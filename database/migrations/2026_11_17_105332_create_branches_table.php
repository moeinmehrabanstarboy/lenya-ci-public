
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('organization_id');

            $table->string('name');
            $table->string('code', 50);

            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();

            $table->string('country_code', 2)->default('IR');
            $table->string('province')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->string('postal_code', 20)->nullable();

            $table->boolean('is_main')->default(false);
            $table->string('status', 30)->default('active');

            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'])
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(['tenant_id', 'organization_id'])
                ->references(['tenant_id', 'id'])
                ->on('organizations')
                ->restrictOnDelete();

            $table->unique(['organization_id', 'code']);
            $table->index(['tenant_id', 'workspace_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
