<?php

namespace App\Models\Stock;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A row in the `stock_locks` registry. Used purely as a transactional mutex: a service inserts the
 * scope row on demand (INSERT IGNORE) and takes SELECT ... FOR UPDATE on it inside the business
 * transaction, so concurrent operations on the same scope are serialized.
 *
 * Why a dedicated table: some natural anchors (notably the purchase order `b_commands`) are MyISAM
 * on legacy databases, where SELECT ... FOR UPDATE is a silent no-op. `stock_locks` is forced to
 * InnoDB, so its row locks are always real. The row is never mutated after creation.
 */
class StockLock extends Model
{
    protected $table = 'stock_locks';

    protected $fillable = ['scope'];

    /**
     * Ensure the row for $scope exists, then take a FOR UPDATE lock on it within the current
     * transaction. Must be called inside an open transaction.
     */
    public static function acquire(string $scope): void
    {
        // CREATE IF MISSING. insertOrIgnore on the unique `scope` cannot duplicate; if a concurrent
        // transaction is inserting the same scope, this waits for it, which also serializes.
        DB::table('stock_locks')->insertOrIgnore([
            'scope' => $scope,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Real row lock (the table is InnoDB). Held until the surrounding transaction commits.
        DB::table('stock_locks')->where('scope', $scope)->lockForUpdate()->first();
    }
}
