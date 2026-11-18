
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained()
                ->restrictOnDelete();

            $table->enum('type', ['personal', 'business']);

            $table->string('name');
            $table->string('slug');

            // برای Workspace شخصی برابر tenant_id است.
            // برای Workspace کسب‌وکار باید NULL باشد.
            $table->unsignedBigInteger('personal_tenant_id')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'id']);
            $table->unique('personal_tenant_id');

            $table->foreign(
                ['personal_tenant_id', 'id'],
                'workspaces_personal_tenant_fk'
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();

            $table->index(['tenant_id', 'type']);
        });

        DB::statement("
            ALTER TABLE workspaces
            ADD CONSTRAINT workspaces_personal_type_check
            CHECK (
                (type = 'personal' AND personal_tenant_id = tenant_id)
                OR
                (type = 'business' AND personal_tenant_id IS NULL)
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
