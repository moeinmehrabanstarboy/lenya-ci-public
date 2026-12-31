<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addKind = ! Schema::hasColumn('operations_inventory_traceability_units', 'kind');
        $addIdentifier = ! Schema::hasColumn('operations_inventory_traceability_units', 'identifier');
        $addIdentifierHash = ! Schema::hasColumn('operations_inventory_traceability_units', 'identifier_hash');

        if ($addKind || $addIdentifier || $addIdentifierHash) {
            Schema::table('operations_inventory_traceability_units', function (Blueprint $table) use (
                $addKind,
                $addIdentifier,
                $addIdentifierHash,
            ): void {
                if ($addKind) {
                    // The later development migration installs an immutable-unit
                    // trigger that validates this canonical identity discriminator.
                    $table->string('kind', 12)->default('lot');
                }

                if ($addIdentifier) {
                    $table->string('identifier', 160)->nullable();
                }

                if ($addIdentifierHash) {
                    $table->char('identifier_hash', 64)->nullable();
                }
            });
        }

        DB::table('operations_inventory_traceability_units')
            ->select(['id', 'tracking_mode', 'lot_number', 'serial_number'])
            ->orderBy('id')
            ->chunkById(500, function ($units): void {
                foreach ($units as $unit) {
                    $kind = ($unit->tracking_mode ?? null) === 'serial' ? 'serial' : 'lot';
                    $identifier = $kind === 'serial'
                        ? ($unit->serial_number ?? null)
                        : ($unit->lot_number ?? null);

                    DB::table('operations_inventory_traceability_units')
                        ->where('id', $unit->id)
                        ->update([
                            'kind' => $kind,
                            'identifier' => $identifier,
                            'identifier_hash' => is_string($identifier) && $identifier !== ''
                                ? hash('sha256', $identifier)
                                : null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_inventory_traceability_units')
            && DB::table('operations_inventory_traceability_units')->exists()) {
            throw new RuntimeException(
                'Canonical traceability identities are part of immutable inventory evidence and cannot be dropped while units exist.',
            );
        }

        $drop = array_values(array_filter(
            ['kind', 'identifier', 'identifier_hash'],
            static fn (string $column): bool => Schema::hasColumn('operations_inventory_traceability_units', $column),
        ));

        if ($drop !== []) {
            Schema::table('operations_inventory_traceability_units', function (Blueprint $table) use ($drop): void {
                $table->dropColumn($drop);
            });
        }
    }
};
