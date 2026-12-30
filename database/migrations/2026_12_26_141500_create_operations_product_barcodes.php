<?php

use App\Services\Operations\BarcodeValue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'ops_product_barcode_events_immutable_update';

    private const DELETE_TRIGGER = 'ops_product_barcode_events_immutable_delete';

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

        if ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER ".self::UPDATE_TRIGGER." BEFORE UPDATE ON operations_product_barcode_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product barcode history is immutable'; END");
            DB::unprepared("CREATE TRIGGER ".self::DELETE_TRIGGER." BEFORE DELETE ON operations_product_barcode_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product barcode history is immutable'; END");
        } else {
            DB::unprepared("CREATE TRIGGER ".self::UPDATE_TRIGGER." BEFORE UPDATE ON operations_product_barcode_events FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Product barcode history is immutable'); END");
            DB::unprepared("CREATE TRIGGER ".self::DELETE_TRIGGER." BEFORE DELETE ON operations_product_barcode_events FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Product barcode history is immutable'); END");
        }
    }

    private function backfillLegacyBarcodes(): void
    {
        // Grouping obeys the current database collation. If it sees a value as
        // duplicated (including case-insensitive collisions), do not guess.
        $uniqueLegacyCodes = DB::table('operations_products')
            ->whereNotNull('barcode')
            ->where('barcode', '!=', '')
            ->select('tenant_id', 'workspace_id', 'barcode')
            ->groupBy('tenant_id', 'workspace_id', 'barcode')
            ->havingRaw('COUNT(*) = 1')
            ->orderBy('tenant_id')
            ->orderBy('workspace_id')
            ->cursor();

        foreach ($uniqueLegacyCodes as $legacy) {
            $product = DB::table('operations_products')
                ->where('tenant_id', $legacy->tenant_id)
                ->where('workspace_id', $legacy->workspace_id)
                ->where('barcode', $legacy->barcode)
                ->first(['id', 'tenant_id', 'workspace_id', 'barcode']);

            if (! $product || (string) $product->barcode !== (string) $legacy->barcode) {
                continue;
            }

            try {
                $value = BarcodeValue::assertProductIdentifier((string) $product->barcode);
            } catch (ValidationException) {
                // Legacy lot/serial payloads are not product-wide identifiers.
                continue;
            }

            if ($value === '' || mb_strlen($value, 'UTF-8') > 512) {
                continue;
            }

            DB::table('operations_product_barcodes')->insertOrIgnore([
                'tenant_id' => $product->tenant_id,
                'workspace_id' => $product->workspace_id,
                'product_id' => $product->id,
                'value' => $value,
                'value_hash' => hash('sha256', $value),
                'format' => null,
                'is_primary' => true,
                'status' => 'active',
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function up(): void
    {
        Schema::create('operations_product_barcodes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->string('value', 512);
            $table->char('value_hash', 64);
            $table->string('format', 32)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_product_barcodes_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_products')
                ->restrictOnDelete();
            $table->foreign('created_by', 'ops_product_barcodes_creator_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'value_hash'], 'ops_product_barcodes_scope_value_uq');
            $table->index(['tenant_id', 'workspace_id', 'product_id', 'status'], 'ops_product_barcodes_product_idx');
        });

        Schema::create('operations_product_barcode_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('event_type', 40);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_product_barcode_events_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_products')
                ->restrictOnDelete();
            $table->foreign('actor_user_id', 'ops_product_barcode_events_actor_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_product_barcode_events_idem_uq');
            $table->index(['tenant_id', 'workspace_id', 'product_id', 'occurred_at'], 'ops_product_barcode_events_timeline_idx');
        });

        $this->backfillLegacyBarcodes();
        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('operations_product_barcode_events');
        Schema::dropIfExists('operations_product_barcodes');
    }
};
