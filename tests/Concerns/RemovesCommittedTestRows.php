<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * For tests that must COMMIT rows so PHP subprocesses can see them (so they cannot use RefreshDatabase).
 *
 * Call snapshotCommittedRows() in setUp() and removeRowsCommittedSinceSnapshot() in a tearDown() that
 * always runs it, so everything the test and its workers committed is removed even when the test fails,
 * and nothing that existed before is touched. Any leftover row fails the test loudly instead of silently
 * breaking whichever test runs next.
 */
trait RemovesCommittedTestRows
{
    /**
     * Per-table state captured before the test: highest id (null when the table is empty or has no id
     * column) and the row count.
     *
     * Tables whose id is not an integer (for example the UUID keyed notifications table) have no
     * high-water mark, so the ids that already existed are recorded instead.
     *
     * @var array<string, array{max_id: ?int, rows: int, has_id: bool, existing_ids: ?list<string>}>
     */
    private array $committedRowsBaseline = [];

    protected function snapshotCommittedRows(): void
    {
        $this->assertSame('naatibasket_test', DB::connection()->getDatabaseName());
        $this->committedRowsBaseline = $this->tableSnapshot();
    }

    /**
     * Delete only rows added since snapshotCommittedRows(): everything with an id above the recorded
     * high-water mark, including rows written by the PHP subprocesses. Foreign key checks are relaxed for
     * the duration because the rows are removed table by table.
     */
    protected function removeRowsCommittedSinceSnapshot(): void
    {
        if ($this->committedRowsBaseline === []) {
            return;
        }

        $this->assertSame('naatibasket_test', DB::connection()->getDatabaseName());

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($this->committedRowsBaseline as $table => $before) {
                if ($before['has_id']) {
                    DB::table($table)->where('id', '>', $before['max_id'] ?? 0)->delete();
                } elseif ($before['existing_ids'] !== null) {
                    DB::table($table)->whereNotIn('id', $before['existing_ids'])->delete();
                }
            }

            // Tables without an id column (pivots) cannot be addressed by a high-water mark, so each
            // is trimmed by the keys that point at rows this test created.
            $this->removeCommittedPivotRows();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $leaks = [];
        foreach ($this->tableSnapshot() as $table => $after) {
            if ($after['rows'] !== $this->committedRowsBaseline[$table]['rows']) {
                $leaks[] = $table.' ('.$this->committedRowsBaseline[$table]['rows'].' -> '.$after['rows'].')';
            }
        }

        $this->assertSame([], $leaks, static::class.' left committed rows behind.');
    }

    /**
     * Role/permission pivots have no id column. Remove only the rows that point at users, roles or
     * permissions created after the baseline.
     */
    private function removeCommittedPivotRows(): void
    {
        $maxUserId = $this->committedRowsBaseline['users']['max_id'] ?? 0;
        $maxRoleId = $this->committedRowsBaseline['roles']['max_id'] ?? 0;
        $maxPermissionId = $this->committedRowsBaseline['permissions']['max_id'] ?? 0;

        foreach (['model_has_roles', 'model_has_permissions'] as $pivot) {
            if (isset($this->committedRowsBaseline[$pivot])) {
                DB::table($pivot)->where('model_type', User::class)->where('model_id', '>', $maxUserId)->delete();
            }
        }

        if (isset($this->committedRowsBaseline['role_has_permissions'])) {
            DB::table('role_has_permissions')
                ->where(fn ($query) => $query->where('role_id', '>', $maxRoleId)->orWhere('permission_id', '>', $maxPermissionId))
                ->delete();
        }
    }

    /**
     * @return array<string, array{max_id: ?int, rows: int, has_id: bool, existing_ids: ?list<string>}>
     */
    private function tableSnapshot(): array
    {
        $database = DB::connection()->getDatabaseName();
        $withId = DB::table('information_schema.columns')
            ->where('table_schema', $database)
            ->where('column_name', 'id')
            ->get(['table_name', 'data_type'])
            ->mapWithKeys(fn ($column): array => [(string) $column->table_name => (string) $column->data_type]);

        // Scoped to the test database only: Schema::getTableListing() would also list other schemas.
        $tables = DB::table('information_schema.tables')
            ->where('table_schema', $database)
            ->where('table_type', 'BASE TABLE')
            ->pluck('table_name')
            ->map(fn ($name): string => (string) $name);

        $snapshot = [];
        foreach ($tables as $table) {
            if ($table === 'migrations') {
                continue;
            }

            $idType = $withId->get($table);
            $hasId = $idType !== null && in_array(strtolower($idType), ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'], true);
            $maxId = $hasId ? DB::table($table)->max('id') : null;
            $existingIds = $idType !== null && ! $hasId
                ? DB::table($table)->pluck('id')->map(fn ($id): string => (string) $id)->all()
                : null;
            $snapshot[$table] = [
                'max_id' => $maxId !== null ? (int) $maxId : null,
                'rows' => DB::table($table)->count(),
                'has_id' => $hasId,
                'existing_ids' => $existingIds,
            ];
        }

        return $snapshot;
    }
}
