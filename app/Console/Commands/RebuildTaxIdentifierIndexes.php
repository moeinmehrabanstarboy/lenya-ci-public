<?php

namespace App\Console\Commands;

use App\Services\Tax\TaxIdentifierBlindIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RebuildTaxIdentifierIndexes extends Command
{
    protected $signature = 'tax:rebuild-identifier-indexes {--batch=100}';

    protected $description = 'Add missing keyed blind-index versions for encrypted taxpayer and fiscal-memory identifiers';

    public function handle(TaxIdentifierBlindIndex $indexes): int
    {
        try {
            $versions = array_keys($indexes->configuredKeys());
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $batch = max(1, min(500, (int) $this->option('batch')));
        $processed = ['taxpayer' => 0, 'fiscal_memory' => 0];

        $sources = [
            [
                'table' => 'taxpayer_profiles',
                'type' => 'taxpayer',
                'column' => 'taxpayer_identifier',
            ],
            [
                'table' => 'tax_fiscal_memories',
                'type' => 'fiscal_memory',
                'column' => 'fiscal_memory_identifier',
            ],
        ];

        foreach ($sources as $source) {
            $failed = false;

            DB::table($source['table'])
                ->select(['id', 'tenant_id', 'workspace_id', $source['column']])
                ->orderBy('id')
                ->chunkById($batch, function ($records) use ($indexes, $source, &$processed, &$failed): bool {
                    foreach ($records as $record) {
                        try {
                            $identifier = Crypt::decryptString((string) $record->{$source['column']});

                            DB::transaction(function () use ($indexes, $source, $record, $identifier): void {
                                $indexes->store(
                                    (int) $record->tenant_id,
                                    (int) $record->workspace_id,
                                    $source['type'],
                                    (int) $record->id,
                                    $identifier,
                                );
                            });

                            $processed[$source['type']]++;
                        } catch (Throwable $exception) {
                            $this->error(
                                'Could not index '.$source['type'].' record #'.(int) $record->id
                                .'; no identifier or secret value was logged.',
                            );
                            $this->line($exception::class);
                            $failed = true;

                            return false;
                        }
                    }

                    return true;
                });

            if ($failed) {
                return self::FAILURE;
            }
        }

        $this->info(
            'Indexed '.$processed['taxpayer'].' taxpayer profile(s) and '
            .$processed['fiscal_memory'].' fiscal memory record(s) across key version(s): '
            .implode(', ', $versions).'.',
        );

        return self::SUCCESS;
    }
}
