<?php

namespace App\Console\Commands;

use App\Services\IPFSService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ResetMessengerForSeedV2 extends Command
{
    protected $signature = 'messenger:reset-for-seed-v2
        {--apply : Execute the destructive reset (dry-run is the default)}
        {--backup= : Absolute or relative path to a verified database backup}
        {--confirm= : Must equal RESET-MESSENGER}
        {--unpin-ipfs : Unpin only Messenger CIDs with no references elsewhere in the database}\n        {--purge-legacy-seeds : Purge old server-side seed words only after every account has migrated to Seed v2}';

    protected $description = 'Dry-run or perform the one-time Messenger data reset required by DAODES Seed v2.';

    public function handle(): int
    {
        $tables = $this->resolveMessengerTables();
        if ($tables === []) {
            $this->error('Не найдены таблицы Messenger. Ничего не изменено.');
            return self::FAILURE;
        }

        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        $legacySeedRows = Schema::hasTable('seed') ? DB::table('seed')->count() : 0;
        $accountsNeedingSeedV2 = Schema::hasTable('user_profiles')
            ? DB::table('users')
                ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
                ->where(function ($query) {
                    $query->whereNull('user_profiles.seed_version')
                        ->orWhere('user_profiles.seed_version', '!=', 2)
                        ->orWhereNull('user_profiles.public_key')
                        ->orWhere('user_profiles.public_key', '');
                })
                ->count()
            : DB::table('users')->count();

        $dependentForeignKeys = $this->dependentForeignKeys($tables);
        $dependentCounts = [];
        foreach ($dependentForeignKeys as $foreignKey) {
            $key = $foreignKey['table'] . '.' . $foreignKey['column'] . ' -> '
                . $foreignKey['parent_table'] . '.' . $foreignKey['parent_column'];
            $dependentCounts[$key] = DB::table($foreignKey['table'])
                ->whereIn(
                    $foreignKey['column'],
                    DB::table($foreignKey['parent_table'])->select($foreignKey['parent_column'])
                )
                ->count();
        }

        $cids = $this->collectMessengerCids($tables);
        $externalReferences = $this->findExternalCidReferences($cids, $tables);
        $safeToUnpin = array_values(array_diff(array_keys($cids), array_keys($externalReferences)));

        $summary = [
            'mode' => $this->option('apply') ? 'apply' : 'dry-run',
            'database' => DB::connection()->getDatabaseName(),
            'created_at' => now()->toIso8601String(),
            'backup' => $this->option('backup') ?: null,
            'tables' => $counts,
            'messenger_rows' => array_sum($counts),
            'total_rows' => array_sum($counts) + array_sum($dependentCounts),
            'dependent_rows' => $dependentCounts,
            'dependent_total' => array_sum($dependentCounts),
            'legacy_seed_records' => $legacySeedRows,
            'accounts_not_migrated_to_seed_v2' => $accountsNeedingSeedV2,
            'purge_legacy_seeds_requested' => (bool) $this->option('purge-legacy-seeds'),
            'ipfs' => [
                'candidate_cids' => array_values(array_keys($cids)),
                'candidate_count' => count($cids),
                'referenced_outside_messenger' => $externalReferences,
                'safe_to_unpin_count' => count($safeToUnpin),
                'unpin_requested' => (bool) $this->option('unpin-ipfs'),
            ],
        ];

        $this->table(
            ['Messenger table', 'Rows'],
            collect($counts)->map(fn ($count, $table) => [$table, $count])->values()->all()
        );
        $this->info('Строк Messenger к удалению: ' . array_sum($counts));
        $this->info('Связанных строк в общих таблицах: ' . array_sum($dependentCounts));
        $this->info('Всего строк к удалению: ' . (array_sum($counts) + array_sum($dependentCounts)));
        $this->info('Старых записей seed на сервере: ' . $legacySeedRows);
        $this->info('Аккаунтов, ещё не перешедших на Seed v2: ' . $accountsNeedingSeedV2);
        $this->info('Найдено IPFS CID: ' . count($cids));
        $this->info('CID с внешними ссылками: ' . count($externalReferences));
        $this->info('CID без обнаруженных внешних ссылок: ' . count($safeToUnpin));

        if (!$this->option('apply')) {
            $this->comment('DRY-RUN: база данных и IPFS не изменены.');
            $this->line('Для выполнения потребуется резервная копия, --apply и --confirm=RESET-MESSENGER.');
            return self::SUCCESS;
        }

        $backupPath = (string) $this->option('backup');
        if (
            $backupPath === ''
            || !is_file($backupPath)
            || filesize($backupPath) <= 0
            || !$this->isReadableGzipBackup($backupPath)
            || filemtime($backupPath) < now()->subDay()->timestamp
        ) {
            $this->error('Нужна читаемая, непустая gzip-резервная копия БД не старше 24 часов. Удаление отменено.');
            return self::FAILURE;
        }

        if ($this->option('confirm') !== 'RESET-MESSENGER') {
            $this->error('Для удаления укажите --confirm=RESET-MESSENGER. Ничего не изменено.');
            return self::FAILURE;
        }

        if ($this->option('purge-legacy-seeds') && $accountsNeedingSeedV2 > 0) {
            $this->error('Нельзя удалять старые seed-записи: не все аккаунты перешли на Seed v2. Messenger reset отменён.');
            return self::FAILURE;
        }

        $manifestDirectory = storage_path('app/private');
        File::ensureDirectoryExists($manifestDirectory);
        $manifestPath = $manifestDirectory . '/messenger-seed-v2-reset-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(6)) . '.json';

        $deleteOrder = $this->deleteOrder($tables);
        $summary['delete_order'] = $deleteOrder;
        $summary['manifest_path'] = $manifestPath;
        $summary['backup_size_bytes'] = filesize($backupPath);
        File::put($manifestPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $deleted = [];
        $deletedDependent = [];
        $legacySeedsDeleted = 0;
        DB::transaction(function () use ($dependentForeignKeys, $deleteOrder, &$deleted, &$deletedDependent, &$legacySeedsDeleted) {
            foreach ($dependentForeignKeys as $foreignKey) {
                $key = $foreignKey['table'] . '.' . $foreignKey['column'] . ' -> '
                    . $foreignKey['parent_table'] . '.' . $foreignKey['parent_column'];
                $deletedDependent[$key] = DB::table($foreignKey['table'])->whereIn(
                    $foreignKey['column'],
                    DB::table($foreignKey['parent_table'])->select($foreignKey['parent_column'])
                )->delete();
            }

            foreach ($deleteOrder as $table) {
                $deleted[$table] = DB::table($table)->delete();
            }

            if ($this->option('purge-legacy-seeds') && Schema::hasTable('seed')) {
                $legacySeedsDeleted = DB::table('seed')->delete();
            }
        });

        $unpinResults = [];
        if ($this->option('unpin-ipfs') && $safeToUnpin !== []) {
            $ipfs = app(IPFSService::class);
            foreach ($safeToUnpin as $cid) {
                try {
                    $unpinResults[$cid] = $ipfs->unpinFile($cid)
                        ? 'unpinned'
                        : 'unpin_returned_false';
                } catch (Throwable $exception) {
                    $unpinResults[$cid] = 'unpin_failed: ' . $exception->getMessage();
                }
            }
        }

        $summary['deleted_rows'] = $deleted;
        $summary['deleted_dependent_rows'] = $deletedDependent;
        $summary['deleted_legacy_seed_rows'] = $legacySeedsDeleted;
        $summary['deleted_total'] = array_sum($deleted) + array_sum($deletedDependent) + $legacySeedsDeleted;
        $summary['ipfs']['unpin_results'] = $unpinResults;
        $summary['completed_at'] = now()->toIso8601String();
        File::put($manifestPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->info('Messenger-данные удалены. Аккаунты, профили, кошельки и общие push-устройства сохранены.');
        $this->info('Удалено строк Messenger: ' . array_sum($deleted));
        $this->info('Удалено связанных строк: ' . array_sum($deletedDependent));
        $this->info('Удалено старых seed-записей: ' . $legacySeedsDeleted);
        $this->info('Всего удалено строк: ' . (array_sum($deleted) + array_sum($deletedDependent) + $legacySeedsDeleted));
        $this->info('Манифест: ' . $manifestPath);
        if (!$this->option('unpin-ipfs')) {
            $this->comment('IPFS pins оставлены без изменений. Для отдельного запуска потребуется --unpin-ipfs.');
        }

        return self::SUCCESS;
    }

    private function isReadableGzipBackup(string $path): bool
    {
        $handle = @gzopen($path, 'rb');
        if ($handle === false) return false;

        try {
            while (!gzeof($handle)) {
                if (gzread($handle, 1024 * 1024) === false) return false;
            }
            return true;
        } catch (Throwable) {
            return false;
        } finally {
            gzclose($handle);
        }
    }

    /**
     * Select only Messenger-owned tables. Generic child tables (for example
     * notifications) are handled row-by-row through their FK to messages,
     * never deleted wholesale.
     */
    private function resolveMessengerTables(): array
    {
        $rows = DB::select(
            "SELECT TABLE_NAME
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        );

        $tables = [];
        foreach ($rows as $row) {
            $name = (string) $row->TABLE_NAME;
            if (
                in_array($name, ['chats', 'messages'], true)
                || str_starts_with($name, 'chat_')
                || str_starts_with($name, 'message_')
            ) {
                $tables[] = $name;
            }
        }

        sort($tables);
        return $tables;
    }

    /**
     * Generic tables with a foreign key to Messenger data are cleaned only
     * for rows that reference Messenger records (e.g. message notifications).
     */
    private function dependentForeignKeys(array $tables): array
    {
        if ($tables === []) return [];

        $foreignKeys = DB::select(
            "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );

        $selected = array_fill_keys($tables, true);
        $protected = ['users', 'user_profiles', 'wallets', 'user_push_devices'];
        $result = [];

        foreach ($foreignKeys as $foreignKey) {
            $child = (string) $foreignKey->TABLE_NAME;
            $parent = (string) $foreignKey->REFERENCED_TABLE_NAME;
            if (
                isset($selected[$parent])
                && !isset($selected[$child])
                && !in_array($child, $protected, true)
            ) {
                $result[] = [
                    'table' => $child,
                    'column' => (string) $foreignKey->COLUMN_NAME,
                    'parent_table' => $parent,
                    'parent_column' => (string) $foreignKey->REFERENCED_COLUMN_NAME,
                ];
            }
        }

        return $result;
    }

    private function collectMessengerCids(array $tables): array
    {
        if ($tables === []) return [];

        $columns = DB::table('information_schema.COLUMNS')
            ->select(['TABLE_NAME', 'COLUMN_NAME'])
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->whereIn('TABLE_NAME', $tables)
            ->whereIn('DATA_TYPE', ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'])
            ->get();

        $cids = [];
        foreach ($columns as $column) {
            $table = (string) $column->TABLE_NAME;
            $name = (string) $column->COLUMN_NAME;
            foreach (DB::table($table)->select($name)->whereNotNull($name)->distinct()->cursor() as $row) {
                $value = $row->{$name};
                if (!is_string($value) || $value === '') continue;
                if (preg_match_all('/(?:Qm[1-9A-HJ-NP-Za-km-z]{44}|b[a-z2-7]{30,})/', $value, $matches) > 0) {
                    foreach ($matches[0] as $cid) {
                        $cids[$cid] = true;
                    }
                }
            }
        }

        return $cids;
    }

    /**
     * Fail closed: if any non-Messenger text field references a candidate CID,
     * that CID is retained. If a scan fails, all candidates are retained.
     */
    private function findExternalCidReferences(array $cids, array $messengerTables): array
    {
        if ($cids === []) return [];

        $columns = DB::table('information_schema.COLUMNS')
            ->select(['TABLE_NAME', 'COLUMN_NAME', 'DATA_TYPE'])
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->whereNotIn('TABLE_NAME', $messengerTables)
            ->whereIn('DATA_TYPE', ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'])
            ->get();

        $references = [];
        $cidChunks = array_chunk(array_keys($cids), 100);
        $patterns = array_map(
            fn (array $chunk) => '~(?:' . implode('|', array_map(fn (string $cid) => preg_quote($cid, '~'), $chunk)) . ')~',
            $cidChunks
        );

        foreach ($columns as $column) {
            $table = (string) $column->TABLE_NAME;
            $name = (string) $column->COLUMN_NAME;
            try {
                foreach (DB::table($table)->select($name)->whereNotNull($name)->cursor() as $row) {
                    $value = $row->{$name};
                    if (!is_string($value) || $value === '') continue;

                    foreach ($patterns as $pattern) {
                        if (preg_match_all($pattern, $value, $matches) > 0) {
                            foreach (array_unique($matches[0]) as $cid) {
                                $references[$cid][$table . '.' . $name] = true;
                            }
                        }
                    }
                }
            } catch (Throwable $exception) {
                foreach (array_keys($cids) as $cid) {
                    $references[$cid]['scan_error:' . $table . '.' . $name] = true;
                }
            }
        }

        foreach ($references as $cid => $locations) {
            $references[$cid] = array_keys($locations);
        }

        return $references;
    }

    /**
     * Return a child-before-parent deletion order using live FK metadata.
     */
    private function deleteOrder(array $tables): array
    {
        $selected = array_fill_keys($tables, true);
        $foreignKeys = DB::select(
            "SELECT TABLE_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );

        $children = [];
        foreach ($foreignKeys as $foreignKey) {
            $child = (string) $foreignKey->TABLE_NAME;
            $parent = (string) $foreignKey->REFERENCED_TABLE_NAME;
            if (isset($selected[$child], $selected[$parent])) {
                $children[$parent][] = $child;
            }
        }

        $state = [];
        $order = [];
        $visit = function (string $table) use (&$visit, &$state, &$order, $children): void {
            if (($state[$table] ?? 0) === 2) return;
            if (($state[$table] ?? 0) === 1) {
                throw new \RuntimeException('Обнаружен цикл внешних ключей в таблицах Messenger: ' . $table);
            }

            $state[$table] = 1;
            foreach (array_unique($children[$table] ?? []) as $child) {
                $visit($child);
            }
            $state[$table] = 2;
            $order[] = $table;
        };

        foreach ($tables as $table) {
            $visit($table);
        }

        return array_values(array_unique($order));
    }
}
