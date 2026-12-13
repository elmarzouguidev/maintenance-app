<?php

namespace App\Support\Stock;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Storage-engine safety for the stock module (audit finding M-2).
 *
 * Stock integrity relies on transactions and SELECT ... FOR UPDATE, which only work on
 * transactional storage engines (InnoDB). The legacy database is mixed-engine: many old tables
 * are MyISAM. The stock tables are created explicitly as InnoDB, but an environment default, a
 * restore, or a manual ALTER could silently turn one into MyISAM and remove every concurrency
 * guarantee without any visible error.
 *
 * This class lets the application (and the `stock:check` command) detect that drift and fail
 * safely instead of silently claiming transactional protection.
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
     * Force a freshly created table to InnoDB. Only applies to MySQL/MariaDB and only when the
     * table exists; on other drivers it is a no-op (SQLite in isolation, for instance, is always
     * transactional). This never touches data, only the table's storage engine.
     */
    public static function ensureInnoDb(string $table): void
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (! $connection->getSchemaBuilder()->hasTable($table)) {
            return;
        }

        $connection->statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
    }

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
     * @return list<string> the stock tables that are not InnoDB (missing tables included)
     */
    public static function nonTransactionalTables(): array
    {
        $broken = [];

        foreach (self::engines() as $table => $engine) {
            if (strcasecmp((string) $engine, 'InnoDB') !== 0) {
                $broken[] = $table;
            }
        }

        return $broken;
    }

    /**
     * Throw if any stock-critical table is not InnoDB. Used by the health command; the receipt
     * flow does not call this on every request (cheap as it is, the deployment check is enough),
     * but it is available to guard critical code paths if desired.
     */
    public static function assertTransactional(): void
    {
        $broken = self::nonTransactionalTables();

        if ($broken !== []) {
            throw new RuntimeException(
                'Stock tables must be InnoDB for transactional locking; found non-InnoDB: '.implode(', ', $broken).'.'
            );
        }
    }
}
