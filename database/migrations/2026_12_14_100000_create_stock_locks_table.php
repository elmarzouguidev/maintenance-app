<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A dedicated table used only as a lock registry (row-level locks via SELECT ... FOR UPDATE). It
 * serializes operations whose natural anchor is a legacy table that is MyISAM on some databases
 * (notably the purchase order `b_commands`): a MyISAM row lock would be a silent no-op, so the
 * receipt flow locks a stock_locks row scoped to the purchase order instead.
 *
 * One row per domain, created on demand under INSERT IGNORE (see StockLock::acquire). The row is
 * never mutated after creation; the transaction only takes a FOR UPDATE lock on it and releases on
 * commit.
 *
 * The storage engine is NOT pinned here: the table is created with the server's configured default.
 * The runtime requirement (transactions + row locking) is enforced separately by
 * App\Support\Stock\SchemaGuard and `php artisan stock:check`, which fail if the actual engine does
 * not support transactions. This keeps the engine a deployment concern, not a migration constant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_locks', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 100)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_locks');
    }
};
