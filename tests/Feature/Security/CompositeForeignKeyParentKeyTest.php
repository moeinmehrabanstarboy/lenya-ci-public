<?php

namespace Tests\\Feature\\Security;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class CompositeForeignKeyParentKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_foreign_keys_reference_primary_or_unique_parent_keys(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('This schema contract test inspects SQLite migration output.');
        }

        $tables = DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'",
        );

        foreach ($tables as $tableRow) {
            $tableName = (string) $tableRow->name;
            $foreignKeys = $this->pragma('foreign_key_list', $tableName);
            $groups = [];

            foreach ($foreignKeys as $foreignKey) {
                $groups[(int) $foreignKey->id][] = $foreignKey;
            }

            foreach ($groups as $group) {
                usort($group, static fn (object $left, object $right): int => (int) $left->seq <=> (int) $right->seq);

                $parentTable = (string) $group[0]->table;
                $referencedColumns = array_map(
                    static fn (object $row): string => (string) $row->to,
                    $group,
                );

                $this->assertContains(
                    $referencedColumns,
                    $this->uniqueParentKeys($parentTable),
                    sprintf(
                        'Foreign key %s(%s) -> %s(%s) must reference an exact primary or unique key.',
                        $tableName,
                        implode(', ', array_map(static fn (object $row): string => (string) $row->from, $group)),
                        $parentTable,
                        implode(', ', $referencedColumns),
                    ),
                );
            }
        }
    }

    /**
     * @return list<list<string>>
     */
    private function uniqueParentKeys(string $tableName): array
    {
        $keys = [];
        $primaryColumns = [];

        foreach ($this->pragma('table_info', $tableName) as $column) {
            $position = (int) $column->pk;

            if ($position > 0) {
                $primaryColumns[$position] = (string) $column->name;
            }
        }

        if ($primaryColumns !== []) {
            ksort($primaryColumns);
            $keys[] = array_values($primaryColumns);
        }

        foreach ($this->pragma('index_list', $tableName) as $index) {
            if ((int) $index->unique !== 1 || (int) ($index->partial ?? 0) === 1) {
                continue;
            }

            $columns = $this->pragma('index_info', (string) $index->name);
            usort($columns, static fn (object $left, object $right): int => (int) $left->seqno <=> (int) $right->seqno);
            $columnNames = array_map(
                static fn (object $column): string => (string) $column->name,
                $columns,
            );

            if ($columnNames !== [] && ! in_array($columnNames, $keys, true)) {
                $keys[] = $columnNames;
            }
        }

        return $keys;
    }

    /**
     * @return list<object>
     */
    private function pragma(string $name, string $tableName): array
    {
        $literal = "'".str_replace("'", "''", $tableName)."'";

        return DB::select("PRAGMA {$name}({$literal})");
    }
}
