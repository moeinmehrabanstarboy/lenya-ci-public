<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'operations_price_list_item_events_no_update';

    private const DELETE_TRIGGER = 'operations_price_list_item_events_no_delete';

    public function up(): void
    {
        Schema::table('operations_price_list_items', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1)->after('unit_price');
        });

        Schema::create('operations_price_list_item_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('price_list_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedInteger('revision');
            $table->string('event_key', 32);
            $table->decimal('from_unit_price', 20, 4)->nullable();
            $table->decimal('to_unit_price', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'price_list_id'], 'ops_price_item_events_list_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_price_lists')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_price_item_events_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_price_item_events_idem_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'price_list_id', 'product_id', 'occurred_at'],
                'ops_price_item_events_history_index',
            );
        });

        DB::table('operations_price_list_items as items')
            ->join('operations_price_lists as lists', function ($join): void {
                $join->on('lists.id', '=', 'items.price_list_id')
                    ->on('lists.tenant_id', '=', 'items.tenant_id')
                    ->on('lists.workspace_id', '=', 'items.workspace_id');
            })
            ->orderBy('items.id')
            ->select([
                'items.id',
                'items.tenant_id',
                'items.workspace_id',
                'items.price_list_id',
                'items.product_id',
                'items.unit_price',
                'items.created_at',
                'lists.currency',
            ])
            ->chunkById(500, function ($items): void {
                foreach ($items as $item) {
                    $key = 'price-list-baseline:'.$item->id;
                    $occurredAt = $item->created_at ?? now();
                    $hash = hash('sha256', json_encode([
                        'item_id' => (int) $item->id,
                        'price_list_id' => (int) $item->price_list_id,
                        'product_id' => (int) $item->product_id,
                        'unit_price' => (string) $item->unit_price,
                        'currency' => (string) $item->currency,
                    ], JSON_THROW_ON_ERROR));

                    DB::table('operations_price_list_item_events')->insertOrIgnore([
                        'tenant_id' => $item->tenant_id,
                        'workspace_id' => $item->workspace_id,
                        'price_list_id' => $item->price_list_id,
                        'product_id' => $item->product_id,
                        'actor_user_id' => null,
                        'revision' => 1,
                        'event_key' => 'baseline',
                        'from_unit_price' => null,
                        'to_unit_price' => $item->unit_price,
                        'currency' => $item->currency,
                        'idempotency_key' => $key,
                        'payload_hash' => $hash,
                        'occurred_at' => $occurredAt,
                        'created_at' => $occurredAt,
                        'updated_at' => $occurredAt,
                    ]);
                }
            }, 'items.id', 'id');

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER operations_price_list_item_events_no_update
                BEFORE UPDATE ON operations_price_list_item_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Price list item events are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER operations_price_list_item_events_no_delete
                BEFORE DELETE ON operations_price_list_item_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Price list item events are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER operations_price_list_item_events_no_update
                BEFORE UPDATE ON operations_price_list_item_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Price list item events are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER operations_price_list_item_events_no_delete
                BEFORE DELETE ON operations_price_list_item_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Price list item events are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::table('operations_price_list_item_events')->exists()) {
            throw new RuntimeException(
                'Price list revision history exists; export and reconcile the immutable audit history before rollback.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('operations_price_list_item_events');

        Schema::table('operations_price_list_items', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};
