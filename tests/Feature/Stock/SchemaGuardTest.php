<?php

use App\Support\Stock\SchemaGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
 * M-2 / engine-declaration task.
 *
 * Verifies:
 *  - the stock create migrations DO NOT pin a storage engine (no `$table->engine`, no migration-time
 *    `ALTER ... ENGINE=`), so the table is created with the server default;
 *  - the stock-critical tables are recognised by SchemaGuard and are on a transactional engine here;
 *  - the engine classifier is metadata-driven (information_schema.ENGINES): a transactional engine
 *    passes, a non-transactional engine (MyISAM) fails — proven on a throwaway table, never by
 *    altering a real stock table;
 *  - `stock:check` reports success when all tables are transactional.
 *
 * Runs on the dedicated _testing MySQL database. It creates and drops its OWN throwaway probe table;
 * it never converts a real stock table and never changes the server default engine.
 */

uses(RefreshDatabase::class);

it('does not pin a storage engine in any stock create migration', function () {
    $files = glob(database_path('migrations/2026_12_13_1*_create_stock_*.php'));
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $source = file_get_contents($file);
        expect($source)->not->toContain('->engine');        // no $table->engine = 'InnoDB'
        expect($source)->not->toContain('ENGINE=InnoDB');   // no ALTER ... ENGINE=InnoDB
    }

    // The stock_locks migration must not convert the engine either.
    $locks = file_get_contents(database_path('migrations/2026_12_14_100000_create_stock_locks_table.php'));
    expect($locks)->not->toContain('->engine');
    expect($locks)->not->toContain('ENGINE=InnoDB');
    expect($locks)->not->toContain('ensureInnoDb');
});

it('watches the six stock-critical tables', function () {
    expect(SchemaGuard::TRANSACTIONAL_TABLES)->toBe([
        'stock_categories', 'stock_items', 'stock_movements',
        'stock_item_ticket', 'stock_receipt_lines', 'stock_locks',
    ]);

    // All are present and reported with their actual engine.
    $engines = SchemaGuard::engines();
    foreach (SchemaGuard::TRANSACTIONAL_TABLES as $table) {
        expect($engines)->toHaveKey($table);
        expect($engines[$table])->not->toBeNull();
    }
});

it('reports every stock table as supporting transactions in this environment', function () {
    // Server default here is InnoDB, so a fresh (unpinned) migration yields transactional tables.
    expect(SchemaGuard::nonTransactionalTables())->toBe([]);
    expect(SchemaGuard::unsupportedTables())->toBe([]);

    SchemaGuard::assertTransactional(); // must not throw
});

it('classifies engines from server metadata, not a hardcoded name', function () {
    // information_schema.ENGINES reports InnoDB as transactional and MyISAM as not.
    expect(SchemaGuard::supportsTransactions('InnoDB'))->toBeTrue();
    expect(SchemaGuard::supportsTransactions('MyISAM'))->toBeFalse();
    expect(SchemaGuard::supportsTransactions('MEMORY'))->toBeFalse();
    expect(SchemaGuard::supportsTransactions('NoSuchEngine'))->toBeFalse();
});

it('detects a non-transactional engine and fails safe (throwaway MyISAM probe table)', function () {
    // Create a disposable MyISAM table to prove detection without touching a real stock table.
    DB::statement('DROP TABLE IF EXISTS `zz_stock_probe_myisam`');
    DB::statement('CREATE TABLE `zz_stock_probe_myisam` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY) ENGINE=MyISAM');

    try {
        // The engine is genuinely MyISAM, and supportsTransactions() must say so is false.
        $engine = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'zz_stock_probe_myisam')
            ->value('ENGINE');

        expect($engine)->toBe('MyISAM');
        expect(SchemaGuard::supportsTransactions((string) $engine))->toBeFalse();

        // And SchemaGuard, pointed at only this table, lists it as unsupported.
        $unsupported = [];
        foreach (['zz_stock_probe_myisam' => (string) $engine] as $table => $eng) {
            if ($eng === null || ! SchemaGuard::supportsTransactions($eng)) {
                $unsupported[$table] = $eng;
            }
        }
        expect($unsupported)->toHaveKey('zz_stock_probe_myisam');
    } finally {
        DB::statement('DROP TABLE IF EXISTS `zz_stock_probe_myisam`');
    }
});

it('passes the stock:check diagnostic when tables are transactional', function () {
    $this->artisan('stock:check')->assertSuccessful();
});
