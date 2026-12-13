<?php

namespace App\Support\Stock;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Storage-engine safety for the stock module (audit finding M-2).
 *
 * Stock integrity relies on database transactions and SELECT ... FOR UPDATE, which only behave
 * atomically on engines that actually support transactions and row-level locking. The legacy
 * database is mixed-engine: many old tables are MyISAM, and the server default could be anything.
 *
 * Migrations no longer pin a storage engine: each stock table is created with the server's
 * configured default. This class is the RUNTIME check that the tables the module depends on are on
 * a transactional engine, so a non-transactional table is detected instead of silently trusting
 * FOR UPDATE. It never alters a table and never changes the engine: it only reads metadata and
 * reports.
 *
 * The check is metadata-driven: it asks information_schema.ENGINES whether the table's ACTUAL engine
 * supports transactions, rather than hardcoding the name "InnoDB". This is the precise technical
 * requirement (transactionality + row locking), so a future transactional engine passes and a
 * non-transactional one (MyISAM, MEMORY, CSV, ...) fails.
 */
class SchemaGuard
{
    /**
     * The tables whose transactions / row locks the stock module depends on.
     *
     * @var list<string>
     */
    public const TRANSACTIONAL_TABLES = [
        'stock_categories',
        'stock_items',
        'stock_movements',
        'stock_item_ticket',
        'stock_receipt_lines',
        'stock_locks',
    ];

    /**
     * The current engine of each watched table, keyed by table name. Tables that do not exist are
     * reported as null.
     *
     * @return array<string, ?string>
     */
    public static function engines(): array
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Non-MySQL drivers are transactional by definition (SQLite) or out of scope.
            return array_fill_keys(self::TRANSACTIONAL_TABLES, $connection->getDriverName());
        }

        $database = $connection->getDatabaseName();

        $rows = $connection->table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $database)
            ->whereIn('TABLE_NAME', self::TRANSACTIONAL_TABLES)
            ->get(['TABLE_NAME', 'ENGINE'])
            ->keyBy('TABLE_NAME');

        $engines = [];

        foreach (self::TRANSACTIONAL_TABLES as $table) {
            $engines[$table] = $rows->has($table) ? $rows[$table]->ENGINE : null;
        }

        return $engines;
    }

    /**
     * Whether the engine named $engine is reported by the server as transactional.
     *
     * Reads information_schema.ENGINES.TRANSACTIONS (YES/NO) so the check follows the server's own
     * capabilities instead of a hardcoded engine name. Unknown or missing engines are treated as
     * non-transactional (fail safe).
     */
    public static function supportsTransactions(string $engine): bool
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Non-MySQL drivers: transactional by definition (SQLite).
            return true;
        }

        $flag = $connection->table('information_schema.ENGINES')
            ->where('ENGINE', $engine)
            ->value('TRANSACTIONS');

        return is_string($flag) && strcasecmp($flag, 'YES') === 0;
    }

    /**
     * The watched table => engine pairs whose engine does not support transactions (missing tables
     * included, reported with a null engine).
     *
     * @return array<string, ?string>
     */
    public static function unsupportedTables(): array
    {
        $broken = [];

        foreach (self::engines() as $table => $engine) {
            if ($engine === null || ! self::supportsTransactions($engine)) {
                $broken[$table] = $engine;
            }
        }

        return $broken;
    }

    /**
     * @return list<string> the stock tables that are not on a transactional engine (missing included)
     */
    public static function nonTransactionalTables(): array
    {
        return array_keys(self::unsupportedTables());
    }

    /**
     * Throw if any stock-critical table is on an engine without transactions. Used by the health
     * command; not called on every request (the deployment check is the gate).
     */
    public static function assertTransactional(): void
    {
        $broken = self::unsupportedTables();

        if ($broken !== []) {
            $detail = collect($broken)
                ->map(fn (?string $engine, string $table): string => $table.' ('.($engine ?? 'absente').')')
                ->implode(', ');

            throw new RuntimeException(
                'Les tables de stock doivent utiliser un moteur transactionnel (transactions + verrous de ligne). '
                .'Moteurs non supportés : '.$detail.'.'
            );
        }
    }
}
