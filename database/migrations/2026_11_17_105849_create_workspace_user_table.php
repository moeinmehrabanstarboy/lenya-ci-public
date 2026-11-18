
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_user', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('user_id');

            // نقش کاربر در همین Workspace
            $table->string('role', 50)->default('member');

            // وضعیت عضویت
            $table->string('status', 30)->default('active');

            $table->timestamps();

            // هر کاربر در هر Workspace فقط یک عضویت دارد.
            $table->unique(
                ['tenant_id', 'workspace_id', 'user_id'],
                'workspace_user_membership_unique'
            );

            // عضویت Workspace حتماً باید متعلق به همان Tenant باشد.
            $table->foreign(
                ['tenant_id', 'workspace_id'],
                'workspace_user_workspace_fk'
            )
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->cascadeOnDelete();

            // کاربر باید ابتدا عضو همان Tenant باشد.
            $table->foreign(
                ['tenant_id', 'user_id'],
                'workspace_user_tenant_membership_fk'
            )
                ->references(['tenant_id', 'user_id'])
                ->on('tenant_user')
                ->cascadeOnDelete();

            $table->index('user_id');
            $table->index(['tenant_id', 'workspace_id', 'role']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_user');
    }
};
