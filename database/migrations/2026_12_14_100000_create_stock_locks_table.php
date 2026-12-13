<?php

declare(strict_types=1);

use App\Support\Stock\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A dedicated, guaranteed-transactional table used only as a lock registry (row-level locks via
 * SELECT ... FOR UPDATE). It serializes operations whose natural anchor is a legacy table that is
 * MyISAM on some databases (notably the purchase order `b_commands`): a MyISAM row lock would be
 * a silent no-op, so the receipt flow locks a stock_locks row scoped to the purchase order instead.
 *
 * One row per domain, created on demand under INSERT IGNORE (see StockLock::for). The row is never
 * mutated after creation; the transaction only takes a FOR UPDATE lock on it and releases on commit.
 *
 * The engine is pinned to InnoDB explicitly (see SchemaGuard) so the lock guarantee is never
 * silently lost to an environment default.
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

        SchemaGuard::ensureInnoDb('stock_locks');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_locks');
    }
};
