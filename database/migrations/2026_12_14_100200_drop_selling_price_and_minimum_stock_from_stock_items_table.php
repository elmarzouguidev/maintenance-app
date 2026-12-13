<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop only uses stock to track its own consumption of spare parts, not to resell them. Two
 * columns therefore carry no business meaning any more:
 *
 *  - selling_price: there is no resale, so a selling price is never used.
 *  - minimum_stock: the "low stock" threshold it powered is removed with it (only out-of-stock,
 *    which needs just `quantity`, remains).
 *
 * Forward-only and safe: it only drops these two nullable-risk columns (both are monetary/quantity
 * settings, not part of any ledger or historical record). The stock ledger (stock_movements) and
 * all receipt/provenance data are untouched. down() re-adds the columns with their original
 * definition and default, without restoring any values (they were configuration, not records).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $table): void {
            $table->dropColumn(['selling_price', 'minimum_stock']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table): void {
            $table->decimal('selling_price', 12, 2)->default(0)->after('purchase_price');
            $table->decimal('minimum_stock', 12, 2)->default(0)->after('selling_price');
        });
    }
};
