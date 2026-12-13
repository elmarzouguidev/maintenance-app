<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link a document line (Finance\Article) to a stock item, optionally.
 *
 * Nullable on purpose: every historical line keeps stock_item_id = NULL and is untouched. The
 * link only records provenance ("this line was a stock part"); it never changes designation,
 * quantity, prices or totals.
 *
 * ENGINE SAFETY: `articles` is a legacy table that is MyISAM on some databases. MyISAM tables
 * cannot carry a foreign key, so stock_item_id is a plain indexed column (no constraint). The
 * model relation (Article::stockItem) still works; because stock items are soft-deleted, a
 * historical line keeps a valid pointer to a soft-deleted item (read with withTrashed()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->unsignedBigInteger('stock_item_id')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex(['stock_item_id']);
            $table->dropColumn('stock_item_id');
        });
    }
};
