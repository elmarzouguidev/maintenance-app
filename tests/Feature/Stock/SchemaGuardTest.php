<?php

use App\Support\Stock\SchemaGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * M-2: the stock-critical tables are created as InnoDB, and the SchemaGuard diagnostic detects a
 * non-transactional engine instead of silently trusting FOR UPDATE. These assertions run on the
 * dedicated _testing MySQL database.
 *
 * The "detects drift" case would require ALTERing a table to MyISAM; that is intentionally NOT
 * done here (schema-mutating, destructive on a shared table). Detection is exercised against the
 * real read-only information_schema (all InnoDB).
 */

uses(RefreshDatabase::class);

it('creates every stock-critical table as InnoDB', function () {
    $engines = SchemaGuard::engines();

    foreach (SchemaGuard::TRANSACTIONAL_TABLES as $table) {
        expect($engines[$table] ?? null)->not->toBeNull();
        expect(strcasecmp((string) $engines[$table], 'InnoDB'))->toBe(0);
    }

    expect(SchemaGuard::nonTransactionalTables())->toBe([]);
    SchemaGuard::assertTransactional(); // must not throw
});

it('reports engine status through the stock:check command', function () {
    $this->artisan('stock:check')->assertSuccessful();
});
