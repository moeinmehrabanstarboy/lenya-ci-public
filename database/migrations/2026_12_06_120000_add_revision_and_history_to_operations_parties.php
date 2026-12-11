<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function dropPartyEventTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS ops_party_events_immutable_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ops_party_events_immutable_delete');
    }

    private function addPartyEventTriggers(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        $this->dropPartyEventTriggers();
        if ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER ops_party_events_immutable_update BEFORE UPDATE ON operations_party_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Party history is immutable'; END");
            DB::unprepared("CREATE TRIGGER ops_party_events_immutable_delete BEFORE DELETE ON operations_party_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Party history is immutable'; END");
        } else {
            DB::unprepared("CREATE TRIGGER ops_party_events_immutable_update BEFORE UPDATE ON operations_party_events FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Party history is immutable'); END");
            DB::unprepared("CREATE TRIGGER ops_party_events_immutable_delete BEFORE DELETE ON operations_party_events FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Party history is immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::table('operations_parties', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::create('operations_party_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('party_id');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('event_key', 40);
            $table->unsignedInteger('from_revision')->nullable();
            $table->unsignedInteger('to_revision');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'party_id'], 'ops_party_events_party_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_parties')
                ->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_party_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'party_id', 'occurred_at'], 'ops_party_events_timeline_index');
        });

        $this->addPartyEventTriggers();
    }

    public function down(): void
    {
        $this->dropPartyEventTriggers();
        Schema::dropIfExists('operations_party_events');

        Schema::table('operations_parties', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};
